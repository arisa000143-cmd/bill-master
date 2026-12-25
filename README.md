# BILL MASTER

**Smart Billing. Simple Business.**

BILL MASTER is a multi-business billing SaaS platform featuring a **PHP 8.2+ / MySQL 8 REST API**, a **responsive Web & installable PWA**, a **Super Admin panel**, and a **native Android Kotlin + Jetpack Compose app**.

## Architecture
- `backend/` — PHP 8.2+ REST API (`/api/v1/...`), PDO prepared statements, RBAC, strict backend tenant isolation (`X-Business-Id`), transactional billing/stock/payments, PDF 1.4 invoice generation, PHPUnit 11 test suite.
- `web/` — Responsive HTML5/CSS3/JS SaaS dashboard & installable PWA (`manifest.json`, `service-worker.js`, Light/Dark mode, offline fallback without caching sensitive API data).
- `android/` — Native Kotlin + Jetpack Compose + MVVM + Retrofit + Room + PDF Share/Print Android application.
- `.github/workflows/` — CI/CD for Backend PHPUnit tests, Frontend/PWA checks, Android Debug APK build, and tagged signed Release APK/AAB.
- `docs/` — [API Documentation](docs/API.md) and [Deployment & Backup Guide](docs/DEPLOYMENT_AND_BACKUP.md).

## Quick Start (Docker)
```bash
cp .env.example .env
docker compose up -d
docker compose exec backend php backend/database/migrate.php
docker compose exec backend php backend/database/seed.php
```
Open `http://localhost:8080`.

## Running Backend Tests Locally
```bash
cd backend
composer install
composer test
```

## Building Android App
```bash
cd android
./gradlew testDebugUnitTest assembleDebug
```
