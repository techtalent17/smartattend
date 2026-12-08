import { createRemoteJWKSet, jwtVerify } from "jose";

const baseHeaders = {
  "Access-Control-Allow-Methods": "GET, POST, OPTIONS",
  "Access-Control-Allow-Headers": "Authorization, Content-Type",
  "Cache-Control": "no-store"
};

function headersFor(request, env) {
  const origin = request.headers.get("Origin");
  const allowed = env.ALLOWED_ORIGIN || "*";
  return {
    ...baseHeaders,
    "Access-Control-Allow-Origin": allowed === "*" ? "*" : (origin === allowed ? allowed : "null"),
    "Vary": "Origin"
  };
}

function json(data, status = 200, headers = {}) {
  return new Response(JSON.stringify(data), {
    status,
    headers: { ...headers, "Content-Type": "application/json; charset=utf-8" }
  });
}

function fail(error, headers) {
  const known = {
    AUTH_REQUIRED: 401,
    INVALID_STUDENT_SESSION: 401,
    FIREBASE_NOT_CONFIGURED: 503,
    INVALID_FIREBASE_TOKEN: 401,
    PROFILE_NOT_FOUND: 403,
    PROFILE_ALREADY_EXISTS: 409,
    PROFILE_NOT_ACTIVE: 403,
    ADMIN_REQUIRED: 403
  };
  return json({ ok: false, error }, known[error] || 400, headers);
}

async function requireFirebaseUser(request, env) {
  const header = request.headers.get("Authorization") || "";
  const token = header.startsWith("Bearer ") ? header.slice(7) : "";
  if (!token) throw new Error("AUTH_REQUIRED");

  const projectId = env.FIREBASE_PROJECT_ID;
  if (!projectId || projectId.startsWith("REPLACE_")) throw new Error("FIREBASE_NOT_CONFIGURED");

  const jwks = createRemoteJWKSet(new URL("https://www.googleapis.com/service_accounts/v1/jwk/securetoken@system.gserviceaccount.com"));
  let payload;
  try {
    ({ payload } = await jwtVerify(token, jwks, {
      issuer: `https://securetoken.google.com/${projectId}`,
      audience: projectId
    }));
  } catch {
    throw new Error("INVALID_FIREBASE_TOKEN");
  }
  if (!payload.sub || !payload.email || payload.email_verified !== true) throw new Error("INVALID_FIREBASE_TOKEN");
  return { uid: String(payload.sub), email: String(payload.email).toLowerCase() };
}

async function requireProfile(request, env) {
  const authHeader = request.headers.get("Authorization") || "";
  const bearer = authHeader.startsWith("Bearer ") ? authHeader.slice(7) : "";
  if (/^[a-f0-9]{64}$/.test(bearer)) {
    const hash = await sha256Hex(bearer);
    const row = await env.DB.prepare("SELECT u.id, u.student_id, u.first_name, u.last_name, u.email, u.role, u.active FROM student_sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at>datetime('now') LIMIT 1").bind(hash).first();
    if (!row) throw new Error("INVALID_STUDENT_SESSION");
    if (!row.active) throw new Error("PROFILE_NOT_ACTIVE");
    return { identity: { uid: row.id, email: row.email }, profile: row };
  }
  const identity = await requireFirebaseUser(request, env);
  const profile = await env.DB.prepare(
    "SELECT id, student_id, first_name, last_name, email, role, active FROM users WHERE id = ? OR lower(email) = ? LIMIT 1"
  ).bind(identity.uid, identity.email).first();
  if (!profile) throw new Error("PROFILE_NOT_FOUND");
  if (!profile.active) throw new Error("PROFILE_NOT_ACTIVE");
  // Secure bootstrap administrator: only the verified, exact configured email is elevated.
  if (env.ADMIN_EMAIL && identity.email === String(env.ADMIN_EMAIL).trim().toLowerCase()) {
    profile.role = "admin";
  }
  return { identity, profile };
}

function isAdmin(profile) {
  return profile.role === "admin";
}

function validDate(value) {
  if (typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const [year, month, day] = value.split("-").map(Number);
  const date = new Date(Date.UTC(year, month - 1, day));
  return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
}

async function sha256Hex(value) {
  const digest = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(value));
  return [...new Uint8Array(digest)].map(x => x.toString(16).padStart(2, "0")).join("");
}
function randomToken() {
  const bytes = crypto.getRandomValues(new Uint8Array(32));
  return [...bytes].map(x => x.toString(16).padStart(2, "0")).join("");
}

async function audit(env, actorUid, action, targetType, targetId, metadata = {}) {
  await env.DB.prepare(
    "INSERT INTO audit_logs (id, actor_uid, action, target_type, target_id, metadata_json) VALUES (?, ?, ?, ?, ?, ?)"
  ).bind(crypto.randomUUID(), actorUid, action, targetType, targetId, JSON.stringify(metadata)).run();
}

export default {
  async fetch(request, env) {
    const headers = headersFor(request, env);
    if (request.method === "OPTIONS") return new Response(null, { status: 204, headers });
    const url = new URL(request.url);

    try {
      if (url.pathname === "/health" && request.method === "GET") {
        return json({
          ok: true,
          service: "smartattend-api",
          database: Boolean(env.DB),
          firebaseProjectConfigured: Boolean(env.FIREBASE_PROJECT_ID)
        }, 200, headers);
      }

      if (!url.pathname.startsWith("/api/")) return json({ ok: false, error: "NOT_FOUND" }, 404, headers);
      if (!env.DB) return json({ ok: false, error: "DATABASE_NOT_CONFIGURED" }, 503, headers);

      if (url.pathname === "/api/student-login" && request.method === "POST") {
        const body = await request.json();
        const studentId = String(body.student_id || "").trim().toUpperCase();
        const password = String(body.password || "");
        if (!/^[A-Z0-9_-]{3,30}$/.test(studentId) || password.length < 8 || password.length > 128) {
          return json({ ok: false, error: "INVALID_LOGIN" }, 400, headers);
        }
        const student = await env.DB.prepare("SELECT id, student_id, first_name, last_name, email, role, active, password_salt, password_hash FROM users WHERE student_id=? LIMIT 1").bind(studentId).first();
        if (!student || !student.active || !student.password_salt || !student.password_hash) return json({ ok: false, error: "INVALID_CREDENTIALS" }, 401, headers);
        const salt = Uint8Array.from(student.password_salt.match(/../g), x => parseInt(x, 16));
        const key = await crypto.subtle.importKey("raw", new TextEncoder().encode(password), "PBKDF2", false, ["deriveBits"]);
        const bits = await crypto.subtle.deriveBits({ name: "PBKDF2", salt, iterations: 120000, hash: "SHA-256" }, key, 256);
        const actual = [...new Uint8Array(bits)].map(x => x.toString(16).padStart(2, "0")).join("");
        if (actual !== student.password_hash) return json({ ok: false, error: "INVALID_CREDENTIALS" }, 401, headers);
        const token = randomToken();
        await env.DB.prepare("INSERT INTO student_sessions (id,user_id,token_hash,expires_at) VALUES (?,?,?,datetime('now','+7 days'))").bind(crypto.randomUUID(), student.id, await sha256Hex(token)).run();
        return json({ ok: true, token, profile: { id: student.id, student_id: student.student_id, first_name: student.first_name, last_name: student.last_name, email: student.email, role: student.role } }, 200, headers);
      }

      if (url.pathname === "/api/register" && request.method === "POST") {
        const identity = await requireFirebaseUser(request, env);
        const existing = await env.DB.prepare(
          "SELECT id FROM users WHERE id = ? OR lower(email) = ? LIMIT 1"
        ).bind(identity.uid, identity.email).first();
        if (existing) throw new Error("PROFILE_ALREADY_EXISTS");
        const body = await request.json();
        const studentId = String(body.student_id || "").trim().toUpperCase();
        const firstName = String(body.first_name || "").trim();
        const lastName = String(body.last_name || "").trim();
        if (!/^[A-Z0-9_-]{4,20}$/.test(studentId) ||
            !/^[\p{L}\s-]{2,30}$/u.test(firstName) ||
            !/^[\p{L}\s-]{2,30}$/u.test(lastName)) {
          return json({ ok: false, error: "INVALID_PROFILE_INPUT" }, 400, headers);
        }
        const duplicate = await env.DB.prepare(
          "SELECT id FROM users WHERE student_id = ? OR user_id = ? LIMIT 1"
        ).bind(studentId, studentId).first();
        if (duplicate) return json({ ok: false, error: "STUDENT_ID_ALREADY_EXISTS" }, 409, headers);
        const role = env.ADMIN_EMAIL && identity.email === String(env.ADMIN_EMAIL).trim().toLowerCase() ? "admin" : "user";
        await env.DB.prepare(
          "INSERT INTO users (id, student_id, user_id, first_name, last_name, email, role, active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)"
        ).bind(identity.uid, studentId, studentId, firstName, lastName, identity.email, role).run();
        await audit(env, identity.uid, role === "admin" ? "admin.bootstrap_registered" : "profile.registered", "user", identity.uid, { student_id: studentId, role });
        return json({ ok: true, profile: { id: identity.uid, student_id: studentId, user_id: studentId, first_name: firstName, last_name: lastName, email: identity.email, role, active: 1 } }, 201, headers);
      }

      if (url.pathname === "/api/me" && request.method === "GET") {
        const { identity, profile } = await requireProfile(request, env);
        return json({ ok: true, identity, profile }, 200, headers);
      }

      if (url.pathname === "/api/students" && request.method === "GET") {
        const { identity, profile } = await requireProfile(request, env);
        if (!isAdmin(profile)) throw new Error("ADMIN_REQUIRED");

        const search = (url.searchParams.get("q") || "").trim().slice(0, 80);
        const limit = Math.min(Math.max(Number(url.searchParams.get("limit")) || 50, 1), 100);
        const offset = Math.max(Number(url.searchParams.get("offset")) || 0, 0);
        const pattern = `%${search}%`;
        const result = await env.DB.prepare(
          "SELECT id, student_id, user_id, first_name, last_name, email, role, active, face_photo_path, created_at FROM users WHERE (? = '' OR student_id LIKE ? OR user_id LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR email LIKE ?) ORDER BY created_at DESC LIMIT ? OFFSET ?"
        ).bind(search, pattern, pattern, pattern, pattern, pattern, limit, offset).all();
        return json({ ok: true, students: result.results || [], limit, offset }, 200, headers);
      }

      if (url.pathname === "/api/students" && request.method === "POST") {
        const { identity, profile } = await requireProfile(request, env);
        if (!isAdmin(profile)) throw new Error("ADMIN_REQUIRED");
        const body = await request.json();
        const studentId = String(body.student_id || "").trim().toUpperCase();
        const firstName = String(body.first_name || "").trim();
        const lastName = String(body.last_name || "").trim();
        const email = String(body.email || "").trim().toLowerCase();
        if (!/^[A-Z0-9_-]{3,30}$/.test(studentId) || !firstName || firstName.length > 80 ||
            !lastName || lastName.length > 80 || (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email))) {
          return json({ ok: false, error: "INVALID_STUDENT_INPUT" }, 400, headers);
        }
        const password = String(body.password || "");
        if (password.length < 8 || password.length > 128) return json({ ok: false, error: "INVALID_STUDENT_PASSWORD" }, 400, headers);
        const id = crypto.randomUUID();
        const saltBytes = crypto.getRandomValues(new Uint8Array(16));
        const salt = [...saltBytes].map(x => x.toString(16).padStart(2, "0")).join("");
        const key = await crypto.subtle.importKey("raw", new TextEncoder().encode(password), "PBKDF2", false, ["deriveBits"]);
        const bits = await crypto.subtle.deriveBits({ name: "PBKDF2", salt: saltBytes, iterations: 120000, hash: "SHA-256" }, key, 256);
        const passwordHash = [...new Uint8Array(bits)].map(x => x.toString(16).padStart(2, "0")).join("");
        await env.DB.prepare(
          "INSERT INTO users (id, student_id, user_id, first_name, last_name, email, role, active, password_salt, password_hash) VALUES (?, ?, ?, ?, ?, ?, 'user', 1, ?, ?)"
        ).bind(id, studentId, studentId, firstName, lastName, email || (studentId.toLowerCase() + "@student.local"), salt, passwordHash).run();
        await audit(env, identity.uid, "student.created", "user", id, { student_id: studentId });
        return json({ ok: true, student: { id, student_id: studentId, user_id: studentId, first_name: firstName, last_name: lastName, email, role: "user", active: 1 } }, 201, headers);
      }


      if (url.pathname === "/api/student-password" && request.method === "POST") {
        const { identity, profile } = await requireProfile(request, env);
        if (!isAdmin(profile)) throw new Error("ADMIN_REQUIRED");
        const body = await request.json();
        const studentId = String(body.student_id || "").trim().toUpperCase();
        const password = String(body.password || "");
        if (!/^[A-Z0-9_-]{3,30}$/.test(studentId) || password.length < 8 || password.length > 128) {
          return json({ ok: false, error: "INVALID_STUDENT_PASSWORD" }, 400, headers);
        }
        const student = await env.DB.prepare("SELECT id FROM users WHERE student_id=? AND role='user' LIMIT 1").bind(studentId).first();
        if (!student) return json({ ok: false, error: "STUDENT_NOT_FOUND" }, 404, headers);
        const saltBytes = crypto.getRandomValues(new Uint8Array(16));
        const salt = [...saltBytes].map(x => x.toString(16).padStart(2, "0")).join("");
        const key = await crypto.subtle.importKey("raw", new TextEncoder().encode(password), "PBKDF2", false, ["deriveBits"]);
        const bits = await crypto.subtle.deriveBits({ name: "PBKDF2", salt: saltBytes, iterations: 120000, hash: "SHA-256" }, key, 256);
        const passwordHash = [...new Uint8Array(bits)].map(x => x.toString(16).padStart(2, "0")).join("");
        await env.DB.prepare("UPDATE users SET password_salt=?, password_hash=? WHERE id=?").bind(salt, passwordHash, student.id).run();
        await env.DB.prepare("DELETE FROM student_sessions WHERE user_id=?").bind(student.id).run();
        await audit(env, identity.uid, "student.password_reset", "user", student.id, { student_id: studentId });
        return json({ ok: true }, 200, headers);
      }

      if (url.pathname === "/api/qr-sessions" && request.method === "POST") {
        const { identity, profile } = await requireProfile(request, env);
        if (!isAdmin(profile)) throw new Error("ADMIN_REQUIRED");
        const body = await request.json();
        const date = String(body.date || "");
        if (!validDate(date)) return json({ ok: false, error: "INVALID_DATE_FILTER" }, 400, headers);
        const token = randomToken();
        const tokenHash = await sha256Hex(token);
        const id = crypto.randomUUID();
        await env.DB.prepare(
          "UPDATE qr_sessions SET active = 0 WHERE created_by = ? AND active = 1"
        ).bind(identity.uid).run();
        await env.DB.prepare(
          "INSERT INTO qr_sessions (id, token_hash, created_by, attendance_date, expires_at, active) VALUES (?, ?, ?, ?, datetime('now', '+10 minutes'), 1)"
        ).bind(id, tokenHash, identity.uid, date).run();
        await audit(env, identity.uid, "qr_session.created", "qr_session", id, { date, expires_minutes: 10 });
        return json({ ok: true, session: { id, token, date, expires_in_seconds: 600 } }, 201, headers);
      }

      if (url.pathname === "/api/attendance/qr" && request.method === "POST") {
        const { identity, profile } = await requireProfile(request, env);
        const body = await request.json();
        const token = String(body.token || "");
        if (!/^[a-f0-9]{64}$/.test(token)) return json({ ok: false, error: "INVALID_QR_CODE" }, 400, headers);
        const tokenHash = await sha256Hex(token);
        const session = await env.DB.prepare(
          "SELECT id, attendance_date FROM qr_sessions WHERE token_hash = ? AND active = 1 AND expires_at > datetime('now') LIMIT 1"
        ).bind(tokenHash).first();
        if (!session) return json({ ok: false, error: "QR_EXPIRED_OR_INVALID" }, 410, headers);
        const id = crypto.randomUUID();
        const result = await env.DB.prepare(
          "INSERT OR IGNORE INTO attendance (id, user_id, attendance_date, status, source) VALUES (?, ?, ?, 'Present', 'qr')"
        ).bind(id, profile.id, session.attendance_date).run();
        if (result.meta.changes === 1) {
          await audit(env, identity.uid, "attendance.qr_recorded", "attendance", id, { date: session.attendance_date, session_id: session.id });
        }
        return json({ ok: true, recorded: result.meta.changes === 1, date: session.attendance_date, message: result.meta.changes === 1 ? "Attendance marked" : "Attendance already marked for this date" }, 200, headers);
      }

      if (url.pathname === "/api/attendance" && request.method === "GET") {
        const { identity, profile } = await requireProfile(request, env);
        const date = url.searchParams.get("date") || "";
        const from = url.searchParams.get("from") || "";
        const to = url.searchParams.get("to") || "";
        const studentId = url.searchParams.get("student_id") || "";
        if ((date && !validDate(date)) || (from && !validDate(from)) || (to && !validDate(to))) {
          return json({ ok: false, error: "INVALID_DATE_FILTER" }, 400, headers);
        }
        let sql = "SELECT a.id, u.student_id, u.first_name, u.last_name, u.email, a.attendance_date, a.status, a.source, a.created_at FROM attendance a JOIN users u ON u.id = a.user_id WHERE 1 = 1";
        const values = [];
        if (!isAdmin(profile)) {
          sql += " AND a.user_id = ?";
          values.push(profile.id);
        } else if (studentId) {
          sql += " AND u.student_id = ?";
          values.push(studentId);
        }
        if (date) { sql += " AND a.attendance_date = ?"; values.push(date); }
        if (from) { sql += " AND a.attendance_date >= ?"; values.push(from); }
        if (to) { sql += " AND a.attendance_date <= ?"; values.push(to); }
        sql += " ORDER BY a.attendance_date DESC, u.student_id ASC LIMIT 500";
        const result = await env.DB.prepare(sql).bind(...values).all();
        return json({ ok: true, attendance: result.results || [] }, 200, headers);
      }

      if (url.pathname === "/api/attendance" && request.method === "POST") {
        const { identity, profile } = await requireProfile(request, env);
        if (!isAdmin(profile)) throw new Error("ADMIN_REQUIRED");
        const body = await request.json();
        const studentId = String(body.student_id || "").trim().toUpperCase();
        const date = String(body.date || "");
        const status = String(body.status || "Present");
        if (!/^[A-Z0-9_-]{3,30}$/.test(studentId) || !validDate(date) ||
            !["Present", "Absent", "Late"].includes(status)) {
          return json({ ok: false, error: "INVALID_ATTENDANCE_INPUT" }, 400, headers);
        }
        const student = await env.DB.prepare(
          "SELECT id FROM users WHERE student_id = ? AND active = 1 LIMIT 1"
        ).bind(studentId).first();
        if (!student) return json({ ok: false, error: "STUDENT_NOT_FOUND" }, 404, headers);
        const id = crypto.randomUUID();
        const result = await env.DB.prepare(
          "INSERT OR IGNORE INTO attendance (id, user_id, attendance_date, status, source) VALUES (?, ?, ?, ?, 'admin_api')"
        ).bind(id, student.id, date, status).run();
        if (result.meta.changes === 1) {
          await audit(env, identity.uid, "attendance.recorded", "attendance", id, { student_id: studentId, date, status });
        }
        return json({ ok: true, recorded: result.meta.changes === 1, student_id: studentId, date, status }, result.meta.changes === 1 ? 201 : 200, headers);
      }

      return json({ ok: false, error: "NOT_FOUND" }, 404, headers);
    } catch (error) {
      const message = ["AUTH_REQUIRED", "FIREBASE_NOT_CONFIGURED", "INVALID_FIREBASE_TOKEN",
        "PROFILE_NOT_FOUND", "PROFILE_ALREADY_EXISTS", "PROFILE_NOT_ACTIVE", "ADMIN_REQUIRED", "INVALID_STUDENT_SESSION"].includes(error.message)
        ? error.message : "REQUEST_FAILED";
      return fail(message, headers);
    }
  }
};
