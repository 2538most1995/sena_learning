# SENA Learning Operations Runbook

เอกสารคู่มือปฏิบัติการสำหรับการสำรองข้อมูล (Backup), การทดสอบกู้คืน (Restore Rehearsal), การตรวจสอบสุขภาพระบบ (Health Check) และการย้อนกลับเวอร์ชัน (Rollback)

## 1. Health & Readiness Endpoint

- URL: `GET /api/health.php`
- Expected Healthy Response: `HTTP 200`, `{"status":"ok","checks":{"database":"ok","storage":"ok"},...}`
- Expected Degraded Response: `HTTP 503`, `{"status":"degraded",...}`
- ห้ามแคช endpoint นี้ (`Cache-Control: no-store, private`)

## 2. Backup & Restore Rehearsal Procedure

### 2.1 Daily Backup (Automated / Scheduled)

1. **Database snapshot (consistent InnoDB dump):**
   ```bash
   mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4 \
     -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -p "$DB_NAME" \
     | gzip > "/secure-backups/sena_learning_$(date +%F_%H%M).sql.gz"
   ```
2. **Uploaded media & certificate assets:**
   ```bash
   tar -czf "/secure-backups/sena_uploads_$(date +%F_%H%M).tar.gz" storage/uploads/
   ```
3. เก็บไฟล์สำรองนอก document root และกำหนดสิทธิ์ `chmod 600` (ห้ามวางไฟล์ `.sql` หรือ `.tar.gz` ใน webroot)

### 2.2 Monthly Restore Rehearsal (Non-Production)

1. สร้างฐานข้อมูลทดสอบชั่วคราว (`sena_learning_restore_test`) บนเครื่องทดสอบแยกอิสระ
2. นำเข้าไฟล์สำรองล่าสุด:
   ```bash
   gunzip -c /secure-backups/sena_learning_YYYY-MM-DD_HHMM.sql.gz \
     | mysql -h 127.0.0.1 -u root -p sena_learning_restore_test
   ```
3. แตก `storage/uploads/` ลงโฟลเดอร์แยก ตรวจสอบความสมบูรณ์ของตารางหลัก (`courses`, `users`, `attempts`, `certificate_settings`, `admin_audit_logs`) และเปิดตรวจ `certificate_view.php?code=...` กับ `api/health.php`
4. บันทึกเวลาที่ใช้กู้คืนจริง (Observed RTO), จุดข้อมูลล่าสุดที่กู้ได้ (Observed RPO), และลบฐานข้อมูลทดสอบทิ้งหลังตรวจเสร็จ

## 3. Pre-Release Deployment Checklist

1. รันตรวจสอบอัตโนมัติในสภาพแวดล้อมก่อนขึ้นจริง:
   ```bash
   find . -maxdepth 3 -name '*.php' -not -path './node_modules/*' -print0 | xargs -0 -n 1 php -l
   npm run typecheck && npm run build
   php tests/run.php
   ```
2. ยืนยันว่าไม่มีไฟล์ดีบัก (`test_*.php`, `output*.html`) ใน webroot และไฟล์ `.htaccess` กับ `storage/uploads/.htaccess` อยู่ในตำแหน่งครบถ้วน
3. สำรองฐานข้อมูลและ `storage/uploads/` ก่อน deploy เสมอ
4. ยืนยันสิทธิ์การตั้งค่าลับ (`config/private.php`, `config/student_api.php`, `config/learning_api.php`, `config/oauth.php`) ยังคงอยู่และไม่อยู่ใน Git
5. ทดสอบหลัง deploy:
   - `GET /api/health.php` -> `200 OK`
   - `GET /.git/HEAD`, `GET /config/config.php`, `GET /sql/schema.sql` -> `403 Forbidden`
   - `GET /index.php`, `GET /help.php`, `GET /sitemap.xml` -> `200 OK`
   - ทดสอบเข้าสู่ระบบผู้ดูแล, เปิดดู `admin/users.php#admin-audit-log`, ทดสอบเรียนหลักสูตรตัวอย่าง

## 4. Rollback Plan

1. **Application Rollback (Git):**
   - จด commit hash ก่อน deploy (`git rev-parse HEAD`) ไว้ทุกครั้ง
   - หากพบปัญหาวิกฤตหลังปล่อย ให้ revert หรือ checkout tag/commit ก่อนหน้า:
     ```bash
     git checkout <previous-known-good-tag-or-commit>
     ```
2. **Database Compatibility & Restore:**
   - การเปลี่ยนสกีมาใน SENA Learning ใช้รูปแบบ additive (`ADD COLUMN`, `CREATE TABLE IF NOT EXISTS`, `ADD UNIQUE KEY`) ภายใต้ `sena_schema_migrations` จึงรองรับโค้ดเวอร์ชันก่อนหน้าโดยไม่ต้อง drop column ทันที
   - หากจำเป็นต้องย้อนข้อมูล ให้หยุดรับทราฟฟิกชั่วคราว (maintenance page) แล้ว restore จาก snapshot ก่อน deploy ที่สร้างไว้ในข้อ 3.3
3. **Post-Rollback Verification:**
   - ตรวจ `GET /api/health.php` -> `200 OK`
   - ตรวจ error log ของ Apache/PHP-FPM และตรวจการล็อกอิน/การดูเกียรติบัตร
