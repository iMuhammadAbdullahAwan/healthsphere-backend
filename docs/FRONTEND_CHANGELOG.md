# Backend Changes — Frontend Integration Guide

This document lists everything that changed in the backend during the recent bug-fix/implementation pass, organized by what a **frontend developer** needs to know: what's new, what's different, what's a pure bug fix requiring no client change, and what will actually break existing client code if not updated.

Legend: 🆕 new · ⚠️ breaking / requires a client change · 🐛 bug fix (behavior corrected, usually invisible to a correct client) · ℹ️ informational only

---

## 1. Profile — phone number now required on update ⚠️

**Endpoints:** `PUT /api/users/profile`, `PUT /api/admin/users/{id}/profile`, `PUT /api/super-admin/users/{id}/profile`

- Registration (`POST /api/auth/register`) is **unchanged** — `phone` is still optional there.
- Editing an existing profile now **requires** `phone` in the request body, even if you're only changing another field (e.g. just `full_name`). Omitting it returns `422`:
  ```json
  { "status": 422, "message": "Validation failed. Please check your input.", "data": { "errors": { "phone": "Phone number is required." } } }
  ```
- **Action required:** the profile-edit form must always send the user's current (or newly entered) `phone` value along with any other field being updated — you can no longer submit a partial update that omits it.
- Existing users with no phone on file (from before this change) can still log in and use every other endpoint normally; they just can't successfully call profile-update without providing a phone at the same time.

---

## 2. Steps / Live Tracking — new session-based endpoints 🆕

The old model (`POST /api/steps/auto-session` blindly overwriting "today's" row) is replaced with an explicit live-tracking session, matching how a stopwatch/timer actually behaves. **The old endpoint still works** for backward compatibility, but new clients should migrate to the new flow.

### New endpoints

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/api/steps/tracking/start` | Start (or resume) today's live tracking session |
| PATCH | `/api/steps/tracking/live` | Push a live progress update to that session |
| POST | `/api/steps/tracking/stop` | Finalize the session into the saved daily history |

**Start:**
```http
POST /api/steps/tracking/start
{ "localDate": "2026-09-23" }   // optional — omit to use the server's date
```
```json
{ "data": { "session_id": 42, "status": "active", "tracking_date": "2026-09-23", "started_at": "...", "steps": 0, "distance_km": 0, "duration_seconds": 0, "calories": 0 } }
```
Calling `start` again while a session is already active returns **the same session** — it's safe to call on every app open without worrying about creating duplicates.

**Live update** (call this periodically while tracking, e.g. every few seconds):
```http
PATCH /api/steps/tracking/live
{ "session_id": 42, "steps": 500, "distanceKm": 0.35, "durationSeconds": 300 }
```
- Send the pedometer's **cumulative total for this session** (not deltas) — same convention as before.
- If the device's step counter was reset (app restart, sensor reset), pass `"reset": true` once so the backend accepts the lower number as the new baseline instead of ignoring it:
  ```json
  { "session_id": 42, "steps": 20, "distanceKm": 0.01, "durationSeconds": 15, "reset": true }
  ```
- **Important:** if the server responds `409 Tracking session is not active`, it means this `session_id` is stale (already stopped, or belongs to a session that no longer exists). Call `start` again to get the current session and resume from there. Do not retry the same `session_id`.

**Stop:**
```http
POST /api/steps/tracking/stop
{ "session_id": 42, "steps": 1200, "distanceKm": 0.8, "durationSeconds": 700 }
```
Calling `stop` twice with the same session is safe (idempotent) — it returns the same finalized result both times rather than double-counting.

### `GET /api/steps/tracking/status` — response enriched (backward compatible) 🆕

Existing `enabled`/`goal` fields are unchanged. Two new fields were added:

```json
{
  "enabled": true,
  "goal": 10000,
  "today_saved": { "steps": 3400, "distance_km": 2.1, "duration_seconds": 1800, "calories": 136, "session_count": 2 },
  "active_session": { "session_id": 42, "tracking_date": "2026-09-23", "started_at": "...", "steps": 500, "distance_km": 0.35, "duration_seconds": 300, "calories": 20 }
}
```
- `today_saved` is the **persisted/historical** total for the day (never includes an in-progress live session).
- `active_session` is `null` when nothing is currently being tracked.
- **This is the fix for the original "Today's Saved and live tracking show mixed-up numbers" bug** — the two are now always separate, clearly-labeled values instead of one ambiguous number. Update the Steps screen to read from `today_saved` for the "today total" card and `active_session` for the live counter, rather than the old single value.

### Legacy `POST /api/steps/auto-session` — still works, minor note ℹ️

Still accepts the exact same request body and still returns `id`/`steps`/`distance_km`/etc. One internal detail changed: the `id`/`session_id` in the response now refers to the new live-session entity rather than a step_sessions row — this only matters if your code was persisting that ID and expecting to `GET /api/steps/sessions/{id}` with it later (it won't find it there anymore; use `today_saved`/`active_session` from the status endpoint instead). Also accepts an optional `localDate` field now, same as the new endpoints.

### 🐛 `GET /api/steps/sessions` — cross-user data leak fixed

This endpoint previously returned **every user's** step sessions instead of just the caller's, due to a query bug. Now correctly scoped. No client change needed — if your app was somehow relying on seeing other users' data here, that was always a bug, not a feature.

---

## 3. Wellness Brain — no more fake scores when there's no data ⚠️ (response shape change)

**Endpoint:** `GET /api/wellness/status`

Previously, a brand-new user with zero logged data still got a fabricated score (~54, "guarded"). Now:

```json
{
  "overall_score": null,
  "health_status": "insufficient_data",
  "has_sufficient_data": false,
  "trend": "stable",
  "ai_advisor": "Not enough health data yet to calculate your wellness score. Log a device reading, a meal, an activity, or a schedule to get started.",
  "domains": {
    "metabolic": { "score": null, "has_data": false, "label": "...", "description": "..." },
    "routine":   { "score": null, "has_data": false, "label": "...", "description": "..." },
    "nutrition": { "score": null, "has_data": false, "label": "...", "description": "..." },
    "activity":  { "score": null, "has_data": false, "label": "...", "description": "..." }
  }
}
```

**Action required:**
- Check `has_sufficient_data` (top-level) and `has_data` (per domain) before rendering a score. If `false`, show an "insufficient data" / "get started" state instead of a number or gauge.
- `overall_score` and each domain's `score` can now be `null` — **update any TypeScript/Dart/Swift types and null-checks accordingly**, they were previously always an `int`.
- For a user who has *some* but not all domains populated (e.g. only logged food), the domains with `has_data: false` will show `score: null` while the ones with data show a real number and `overall_score` reflects only those — this is expected, not a bug.
- Users with data in every domain see **no change at all** — same scores, same formula as before.

---

## 4. Schedules / Reminders

### Schedule edit now correctly updates today's pending reminder 🐛

**Endpoint:** `PUT /api/schedules/{id}`

If you change a schedule's `start_time` (or date/repeat settings), the already-scheduled reminder for today (and any other still-pending occurrence) is now updated to match — this is the fix for "editing a reminder wouldn't let me move it to a later time." No request/response shape change; just works correctly now.

### `reminder_mode: "voice"` / `"both"` no longer meaningful ⚠️

**Endpoints:** `POST /api/schedules`, `PUT /api/schedules/{id}`

These values are now silently normalized to `"notification"` (they never actually triggered voice output on the backend — this was dead functionality). Sending `voice_command_text` is also now ignored — it's no longer part of the write contract.

**Action required:** if the app still has a UI option for "voice reminders," it should be removed or clearly marked as not functional, since the backend has never actually supported it and now explicitly won't store the setting. Sending these values won't error, they're just quietly no-ops.

### 🐛 `DELETE /api/schedules/{id}` — status code fixed

Deleting another user's schedule ID (or a nonexistent one) previously returned **`200 "Schedule deleted successfully"`** instead of `404` — even though nothing was actually deleted (there was never a cross-user data risk; this was purely a wrong status code). Now correctly returns `404`. If you added a workaround treating this endpoint's `200` as ambiguous, it's safe to remove.

---

## 5. Exercise ("AI Therapist") history

### 🐛 Cross-user data leak fixed (this was likely the real cause of "another account's data appearing")

**Endpoints:** `GET /api/exercises`, `GET /api/steps/sessions`

Both previously returned **every user's** rows instead of just the caller's, due to a query bug (unrelated to account delegation/`X-Act-As-User-Id`, which was the original suspected cause). Now correctly scoped. No client change needed.

### Search now covers more fields 🆕 (backward compatible, widening only)

**Endpoint:** `GET /api/exercises?search=...`

Previously only matched `exercise_name`. Now also matches `notes` and `count` (e.g. searching "sore" now finds an entry whose notes say "legs were sore"). Same query param, same response shape — this can only surface *more* results than before, never fewer.

### 🐛 `DELETE /api/exercises/{id}` — status code fixed

Previously returned **`404`** on a successful delete (see section 6 below — same root cause as the device-reading and step-session delete endpoints). Now correctly returns `200`. **If your app had a workaround that treated 404 + "deleted successfully" as success for this endpoint, it can be removed** — the status code is correct now.

---

## 6. 🐛 Delete endpoints — fixed status code bug (was 404, now 200)

**Endpoints affected:** `DELETE /api/devices/readings/{id}`, `DELETE /api/exercises/{id}`, `DELETE /api/steps/sessions/{id}`

These three delete endpoints previously returned HTTP **404 "Not Found"** even on a fully successful delete (the message text said "deleted successfully," but the status code was wrong). If your error handling checked `response.status === 200` (or `!== 404`) to decide whether a delete succeeded, it would have incorrectly shown a "delete failed" error for these three endpoints even though the delete worked. This is now fixed — they return `200` correctly.

**Action required:** if you added any special-case handling to work around this (e.g., "treat 404 as success for these specific endpoints" or "just check the message text instead of status"), it's safe to remove now — the status code can be trusted normally.

---

## 7. Notifications

### `GET /api/notifications/{id}` — now properly scoped to the recipient 🐛 + response enriched 🆕

This endpoint previously had no ownership check at all — any authenticated user could fetch any notification by guessing/incrementing its numeric ID, including another user's private content and the sender's name/email. Now it correctly returns `404` for a notification that isn't yours (same response as a nonexistent ID — it never reveals that a notification exists for someone else).

Two new fields were added to the response, matching what the list endpoint already returns:
```json
{ "data": { "...": "...", "is_read": false, "read_at": null } }
```

---

## 8. Not changed — confirmed backend-correct, so look at the frontend for these

A few originally-reported issues turned out to have no backend cause at all:

- **Device Guider videos / skip button:** no backend content model exists for this; video selection and step ordering are entirely frontend/asset-driven.
- **Camera/gallery shown again during an active reading:** the backend has no "in-progress" state to check — this is a frontend UI-state issue (disable the buttons while the request is in flight).
- **Cancel still shows a result:** the backend never persists a food-analysis result until the separate "save" call; if cancel still shows something, the frontend is either holding stale local state or still firing the save call after cancel.
- **Exercise list not refreshing after delete:** confirmed the backend deletes immediately and the very next list call excludes it — this is a frontend refresh/state issue.
- **Schedule delete button missing:** the backend endpoint is fully functional and unrestricted (see the one known status-code bug in section 4) — if the button isn't rendering, it's not because the backend is blocking it.

---

## 9. FoodLens voice advice — not implemented, needs a product decision

No backend text-to-speech infrastructure exists, and FoodLens doesn't currently generate "advice" text at all (only structured nutrition numbers). Before any voice feature can be built, someone needs to decide (a) what the advice text should say, and (b) whether audio is generated server-side (new backend work, new API field) or client-side (reads existing/future text, no backend change). Nothing to integrate against yet.

---

## Quick checklist for frontend work

- [ ] Profile edit form: always send `phone` alongside any other field change.
- [ ] Steps screen: read `today_saved` and `active_session` separately from `GET /api/steps/tracking/status`; consider migrating live tracking to `start`/`live`/`stop` and handling `409` by restarting the session.
- [ ] Wellness screen: handle `has_sufficient_data: false` / `has_data: false` / `null` scores with an "insufficient data" state; update types to allow `null`.
- [ ] Remove any voice-reminder UI, or mark it as non-functional.
- [ ] Remove any workaround that treated `404` as success for device-reading/exercise/step-session delete.
- [ ] Schedule delete: remove any workaround for the old 200-on-not-found behavior, it's fixed now.
