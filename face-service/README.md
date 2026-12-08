# Face verification service migration

The old `face_service` repository entry is an empty placeholder, not a working Flask service. The PHP scanner currently calls `http://127.0.0.1:5000`, which only works on the same host and is not a deployable URL.

## Target

Run the Python face engine as a private container service (Cloud Run is a practical option). Cloudflare Worker should call it server-to-server using a secret service credential. The browser must never receive that credential.

## Required API contract

- `POST /api/challenge/start`: authenticated user/student context; returns a short-lived, single-use challenge.
- `POST /api/verify_frames`: accepts bounded frame uploads and challenge ID; validates liveness and face match.
- `POST /api/attendance/consume`: atomically consumes a signed, single-use verification token and records attendance through the Worker.
- Enforce payload limits, MIME and image decoding checks, request timeouts, rate limits, replay protection, and structured audit logs.
- Never expose face embeddings, stored face images, or service credentials to public clients.

## Status

Not implemented yet. Do not report face verification as available until a real Python engine is deployed and end-to-end tests pass.
