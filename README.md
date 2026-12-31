# HealthSphere Backend

REST API for HealthSphere, a mobile app that helps people follow their daily health: medicines and tasks, meals, steps, exercise and device readings. It is my final year project for the BS Software Engineering degree at the University of Azad Jammu & Kashmir.

## What it does

- **Accounts:** registration, login, one-time codes, password reset, JWT access and refresh tokens
- **Schedules:** medicine and task reminders with history, cancel and undo
- **Food log:** reads a meal photo with an AI model and stores the nutrition values
- **Steps and exercise:** live step sessions, goals and history
- **Device readings:** values such as blood glucose, blood pressure and weight, with search and filters
- **Wellness score:** a score from 0 to 100, built from readings, routine, nutrition and activity
- **Notifications:** push messages through Firebase Cloud Messaging
- **Reports:** PDF and CSV export, at once or through a background job
- **Admin roles:** a super admin, and user admins who act only for the users assigned to them

## Built with

PHP 8.1, CodeIgniter 4, MySQL or MariaDB, JWT, Firebase, Dompdf and the OpenAI API.

## Run it locally

1. Install the packages: `composer install`
2. Create a `.env` file with your database settings, `JWT_SECRET` and `OPENAI_API_KEY`. Add the `SMTP_` settings for one-time codes by email, and `FIREBASE_CREDENTIALS` for push messages
3. Create the tables: `php spark migrate`
4. Add sample users: `php spark db:seed UserSeeder`
5. Start the server: `php spark serve`

Reminders and reports need two background commands: `php spark task:schedule` every minute, and `php spark queue:work`.

## Tests

`vendor/bin/phpunit`

The API tests check, among other things, that one user can never read another user's data.

## Documentation

Every endpoint is described in the [docs](./docs) folder. A Postman collection is in the [postman](./postman) folder.
