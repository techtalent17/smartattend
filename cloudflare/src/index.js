import { createRemoteJWKSet, jwtVerify } from "jose";

const corsHeaders = {
  "Access-Control-Allow-Origin": "*",
  "Access-Control-Allow-Methods": "GET, POST, OPTIONS",
  "Access-Control-Allow-Headers": "Authorization, Content-Type",
  "Cache-Control": "no-store"
};

function json(data, status = 200) {
  return new Response(JSON.stringify(data), {
    status,
    headers: { ...corsHeaders, "Content-Type": "application/json; charset=utf-8" }
  });
}

async function requireFirebaseUser(request, env) {
  const header = request.headers.get("Authorization") || "";
  const token = header.startsWith("Bearer ") ? header.slice(7) : "";
  if (!token) throw new Error("AUTH_REQUIRED");

  const projectId = env.FIREBASE_PROJECT_ID;
  if (!projectId || projectId.startsWith("REPLACE_")) throw new Error("FIREBASE_NOT_CONFIGURED");

  const jwks = createRemoteJWKSet(new URL("https://www.googleapis.com/service_accounts/v1/jwk/securetoken@system.gserviceaccount.com"));
  const { payload } = await jwtVerify(token, jwks, {
    issuer: `https://securetoken.google.com/${projectId}`,
    audience: projectId
  });
  if (!payload.sub || !payload.email) throw new Error("INVALID_FIREBASE_TOKEN");
  return payload;
}

export default {
  async fetch(request, env) {
    if (request.method === "OPTIONS") return new Response(null, { headers: corsHeaders });
    const url = new URL(request.url);

    if (url.pathname === "/health" && request.method === "GET") {
      return json({ ok: true, service: "smartattend-api", database: Boolean(env.DB), firebaseProjectConfigured: Boolean(env.FIREBASE_PROJECT_ID && !env.FIREBASE_PROJECT_ID.startsWith("REPLACE_")) });
    }

    if (url.pathname === "/api/me" && request.method === "GET") {
      try {
        const identity = await requireFirebaseUser(request, env);
        const user = await env.DB.prepare("SELECT id, student_id, first_name, last_name, email, role, active FROM users WHERE id = ? LIMIT 1").bind(identity.sub).first();
        return json({ ok: true, identity: { uid: identity.sub, email: identity.email }, profile: user || null });
      } catch (error) {
        const status = error.message === "AUTH_REQUIRED" ? 401 : 403;
        return json({ ok: false, error: error.message || "AUTH_FAILED" }, status);
      }
    }

    if (url.pathname === "/api/attendance" && request.method === "POST") {
      try {
        const identity = await requireFirebaseUser(request, env);
        const profile = await env.DB.prepare("SELECT id, active, role FROM users WHERE id = ? LIMIT 1").bind(identity.sub).first();
        if (!profile || !profile.active) return json({ ok: false, error: "PROFILE_NOT_ACTIVE" }, 403);
        if (profile.role !== "admin") return json({ ok: false, error: "ADMIN_REQUIRED" }, 403);
        const body = await request.json();
        const date = String(body.date || "");
        const status = String(body.status || "Present");
        if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || !["Present", "Absent", "Late"].includes(status)) {
          return json({ ok: false, error: "INVALID_ATTENDANCE_INPUT" }, 400);
        }
        const id = crypto.randomUUID();
        const result = await env.DB.prepare(
          "INSERT OR IGNORE INTO attendance (id, user_id, attendance_date, status, source) VALUES (?, ?, ?, ?, 'admin_api')"
        ).bind(id, identity.sub, date, status).run();
        return json({ ok: true, recorded: result.meta.changes === 1, date, status }, result.meta.changes === 1 ? 201 : 200);
      } catch (error) {
        const status = error.message === "AUTH_REQUIRED" ? 401 : 400;
        return json({ ok: false, error: error.message || "REQUEST_FAILED" }, status);
      }
    }

    return json({ ok: false, error: "NOT_FOUND" }, 404);
  }
};
