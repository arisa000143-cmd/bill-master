# Deployment, Security & Database Backup Guide

## 1. Production Environment Setup
1. Copy `.env.example` to `.env` and set strong values:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_SECRET=<64-char-random-hex>` (`openssl rand -hex 32`)
   - `DB_CONNECTION=mysql` and strong `DB_PASSWORD`
2. Configure HTTPS/TLS termination via Nginx or Caddy pointing document root to `backend/public`.
3. Never commit `.env`, `*.keystore`, or database dumps to GitHub.

## 2. Database Backup & Restore (MySQL 8)

### Automated Daily Backup
```bash
mysqldump --single-transaction --routines --triggers \
  -h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" \
  | gzip > "/backups/bill_master_$(date +%F_%H%M).sql.gz"
```

### Restore from Backup
```bash
gunzip -c /backups/bill_master_YYYY-MM-DD_HHMM.sql.gz \
  | mysql -h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE"
```

## 3. Security Checklist Before Commercial Launch
- [ ] HTTPS enabled with HSTS
- [ ] `APP_DEBUG=false` in `.env`
- [ ] Default Super Admin password changed immediately after seeding
- [ ] Automated off-site MySQL backups tested via restore drill
- [ ] Android release keystore stored only in GitHub Secrets (`ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`)
