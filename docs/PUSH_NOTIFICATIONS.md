# Push Notifications Frontend Guide

This guide is for frontend and mobile developers integrating HealthSphere push notifications.

## What Changed

HealthSphere now supports real-time push notifications through Firebase Cloud Messaging (FCM).

When the backend creates a notification, it can now:

- save the notification in the database,
- deliver the event over WebSocket when the app is open,
- and send a native push notification to the device notification tray.

## Flow Overview

1. The app signs in and receives a JWT access token.
2. The app obtains an FCM device token from Firebase on the client.
3. The app sends that token to the backend.
4. The backend stores the token in `device_tokens`.
5. When the backend creates a notification, it sends a push to all stored tokens for the target user(s).

## Required Backend Endpoints

### Register Device Token

**Endpoint:** `POST /api/notification/register-token`

**Auth:** Bearer token required

**Body:**
```json
{
  "token": "fcm-device-token-here",
  "device_type": "android"
}
```

**Notes:**
- Call this after login and whenever Firebase issues a fresh device token.
- `device_type` can be `android` or `ios`.

### Remove Device Token

**Endpoint:** `DELETE /api/notification/token`

**Auth:** Bearer token required

**Body:**
```json
{
  "token": "fcm-device-token-here"
}
```

**Notes:**
- Call this on logout or when the token is no longer valid.

## Frontend Responsibilities

- Request notification permission from the user.
- Initialize Firebase in the client app.
- Collect the FCM token after permission is granted.
- Send the token to the backend with the current access token.
- Refresh the token when Firebase rotates it.
- Remove the token on logout.

## Recommended Client Flow

```text
Login -> get access token -> request notification permission -> fetch FCM token -> POST token to backend
```

On logout:

```text
DELETE token from backend -> clear local auth state -> sign out from Firebase if needed
```

## Suggested Payload Handling

When the backend sends a push, it includes:

- `notification_type`
- `related_id`
- `notification_id`

Use these fields to deep-link the user into the correct screen.

Example:

```json
{
  "notification_type": "schedule_reminder",
  "related_id": "42",
  "notification_id": "128"
}
```

## Mobile UI Behavior

- Show the push notification in the system tray.
- If the user taps it, open the matching notification or schedule screen.
- Refresh the notifications list when the app resumes.
- Keep unread badge counts in sync with `/api/notifications/unread-count`.

## Deployment Prerequisites

- `firebase-service-account.json` must exist at the project root on the server.
- The server must have PHP 8.1+.
- The CLI PHP runtime must have `ext-sodium` enabled.
- Composer dependencies must be installed with `composer install`.

## Postman Testing

Use the collection requests under the Notifications folder to test token registration and removal.
