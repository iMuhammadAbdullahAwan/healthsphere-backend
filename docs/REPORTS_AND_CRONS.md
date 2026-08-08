# HealthSphere Cron Jobs, Notifications & Reports Guide

This guide provides complete documentation for configuring background automated tasks (cron jobs), real-time notifications, and exporting user health data in PDF and CSV formats.

---

## 1. Automated Cron Jobs & Background Workers

HealthSphere utilizes two primary background commands to manage scheduled tasks and process asynchronous job queues.

### A. The Master Task Scheduler (`task:schedule`)
The master scheduler evaluates all configured tasks every minute and runs those that match the current schedule.

**Configured Automated Tasks:**
- `schedules:dispatch-reminders` (Every minute): Scans pending routine occurrences and enqueues high-priority real-time reminders. Stale pending occurrences (> 1 hour overdue) are automatically archived as "missed".
- `wellness:reminders` (Hourly): Sends hydration, nutrition, and physical activity prompts tailored to the time of day.
- `diet:generate` (Daily at 5:00 AM): Automatically generates or refreshes personalized 7-day AI diet plans and caloric targets based on user BMR and health goals.
- `schedules:generate-logs` (Daily at Midnight): Generates routine occurrences (`schedule_logs`) for the upcoming 7 days.
- `wellness:analyze` (Weekly on Sunday at 10:00 PM): Analyzes user weekly hydration, posture, exercise consistency, and meal logs to generate AI wellness insights.

#### Linux / macOS Crontab Configuration
Add the following line to your server's crontab (`crontab -e`):
```bash
* * * * * cd /path/to/healthsphere-backend && php spark task:schedule >> /dev/null 2>&1
```

#### IONOS / Shared Hosting Webhook Configuration (Web Cron)
In IONOS or shared hosting environments where CLI access is restricted, configure a Web Cron job (HTTP GET request) to run every minute:
- **Webhook Endpoint:** `https://yourdomain.com/api/cron/run?token=healthsphere_secure_cron_token_2026`
- **Interval:** Every 1 minute
- **Behavior:** The webhook securely authenticates the token, instantiates and executes scheduled tasks directly in PHP memory (dispatching reminders, processing job queues, generating diet plans), and returns a clean JSON summary.

#### Windows Task Scheduler Configuration
1. Open Windows Task Scheduler and click **Create Task**.
2. **General:** Name it `HealthSphere Task Scheduler`. Choose "Run whether user is logged on or not".
3. **Triggers:** Click **New**, select "Daily", and under Advanced Settings, check **Repeat task every: 1 minute** for a duration of "Indefinitely".
4. **Actions:** Click **New**, set Action to "Start a program".
   - **Program/script:** `php` (or full path like `C:\xampp\php\php.exe`)
   - **Add arguments:** `spark task:schedule`
   - **Start in:** `C:\xampp\htdocs\healthsphere-backend`
5. Click **OK** and enter your Windows credentials.

---

### B. The Background Queue Worker (`queue:work`)
The queue worker processes background tasks asynchronously, such as sending emails, delivering real-time push notifications, executing ML inference tasks, and compiling heavy PDF/CSV data exports.

#### Running as a Background Daemon (Linux - Supervisord)
Create `/etc/supervisor/conf.d/healthsphere-queue.conf`:
```ini
[program:healthsphere-queue]
process_name=%(program_name)s_%(process_num)02d
command=php /path/to/healthsphere-backend/spark queue:work --sleep=3
autostart=true
autorestart=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/path/to/healthsphere-backend/writable/logs/queue.log
```
Run `supervisorctl reread` and `supervisorctl update`.

#### Running on Windows
You can run the queue worker continuously in PowerShell:
```powershell
cd C:\xampp\htdocs\healthsphere-backend
php spark queue:work --sleep=3
```
*(Alternatively, configure it as a Windows Service using NSSM - Non-Sucking Service Manager).*

---

## 2. Notification System Architecture

HealthSphere provides an end-to-end notification delivery system supporting WebSocket real-time delivery and fallback polling.

### Dispatching Reminders
When routines are due, `schedules:dispatch-reminders` enqueues notifications using the `queue_notification()` helper:
```php
queue_notification(
    userIds: [$userId],
    message: "Time to take your medicine: Lisinopril",
    type: "schedule_reminder",
    createdBy: 0, // System
    extra: ['link' => '/schedules/10']
);
```

### Real-Time WebSocket Server
Start the dedicated WebSocket notification server on port 8084:
```bash
php spark notification:server
```
Clients connect securely with their JWT:
```javascript
const ws = new WebSocket('ws://localhost:8084?access_token=YOUR_JWT_HERE');
ws.onmessage = (event) => {
    const payload = JSON.parse(event.data);
    if (payload.type === 'notification') {
        alert(payload.data.message);
    }
};
```

---

## 3. Reports & Data Exports API (PDF & CSV)

The HealthSphere API provides versatile export capabilities allowing users and therapists to extract health data, compliance summaries, biomarker logs, and nutritional history in standard formats.

### Base URL & Authentication
All endpoints are under `http://your-domain.com/api/reports` and require a valid Bearer JWT.

---

### A. Synchronous Data Export (`GET /api/reports/export`)
Instantly generates and downloads a professional report or dataset.

**Query Parameters:**
- `format` (required): `pdf` or `csv`
- `module` (optional): `all` (default), `scheduler`, `device_guider`, `food_lens`, `steps`, `therapist`

#### Examples:
**1. Download Comprehensive PDF Executive Summary:**
```bash
curl -X GET "http://localhost/api/reports/export?format=pdf&module=all" \
     -H "Authorization: Bearer <your_jwt_token>" \
     --output HealthReport.pdf
```
*(Includes beautiful executive summary charts, adherence rates, biomarker histories, and therapeutic exercise records).*

**2. Download Routine Adherence CSV:**
```bash
curl -X GET "http://localhost/api/reports/export?format=csv&module=scheduler" \
     -H "Authorization: Bearer <your_jwt_token>" \
     --output ScheduleHistory.csv
```

**3. Download Full Platform Data Archive (ZIP of CSVs):**
```bash
curl -X GET "http://localhost/api/reports/export?format=csv&module=all" \
     -H "Authorization: Bearer <your_jwt_token>" \
     --output HealthArchive.zip
```
*(Returns a ZIP archive containing `summary_stats.csv`, `schedule_history.csv`, `device_readings.csv`, `food_logs.csv`, `step_sessions.csv`, and `exercise_logs.csv`).*

---

### B. Asynchronous Report Request (`POST /api/reports/request-async`)
For very large datasets or background report generation without blocking the client.

**Request Body (JSON):**
```json
{
  "format": "pdf",
  "module": "all"
}
```

**Response (202 Accepted):**
```json
{
  "status": true,
  "message": "Report requested successfully",
  "data": {
    "job_id": 42,
    "status": "queued",
    "message": "Report generation queued successfully. You will receive a notification when it's ready."
  }
}
```

**Workflow:**
1. The request enqueues a `generate_report` job into `job_queue`.
2. The background worker (`php spark queue:work`) processes the job, generates the PDF/CSV file, and saves it in `writable/uploads/reports/`.
3. The system automatically creates a real-time push notification alerting the user with a direct download link.

---

### C. Download Generated Report (`GET /api/reports/download`)
Retrieves a report generated asynchronously.

**Query Parameter:**
- `file`: The exact filename returned in the notification (e.g., `healthsphere_all_report_20260518_221000.pdf`)

**Example:**
```bash
curl -X GET "http://localhost/api/reports/download?file=healthsphere_all_report_20260518_221000.pdf" \
     -H "Authorization: Bearer <your_jwt_token>" \
     --output MyHealthReport.pdf
```
