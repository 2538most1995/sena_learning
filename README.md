# SENA Learning

เว็บแอปจัดการเรียนรู้ สร้างด้วย PHP, MySQL, Tailwind CSS และ TypeScript สำหรับ MAMP

## ความสามารถหลัก

- ประชาชนทั่วไปสมัครด้วยอีเมล หรือเข้าสู่ระบบด้วย Google และ LINE ได้
- หลักสูตรสาธารณะเริ่มได้โดยกรอกชื่อ หลักสูตรสมาชิกต้องเข้าสู่ระบบ นักศึกษา ศกร. เข้าสู่ระบบด้วยเลขบัตรประชาชน 13 หลัก
- คลังชุดข้อสอบกลาง เลือกแทรกในลำดับการเรียนได้อิสระ
- บทเรียนรองรับ HTML/ข้อความ, วิดีโอ URL, embed code และลิงก์สื่อ
- ออกเกียรติบัตรอัตโนมัติเมื่อเรียนครบและคะแนนรวมผ่านเกณฑ์
- ดาวน์โหลดเกียรติบัตรเป็น PNG หรือ PDF จาก layout เดียวกับหน้าออกแบบ
- กำหนดสิทธิ์ผู้ดูแลให้บัญชีผู้ใช้ และตั้งรหัสผ่านใหม่ให้ประชาชนทั่วไปได้
- จัดการหน้าเรียนด้วย 15 เทมเพลต พร้อมพรีวิว จัดลำดับส่วนประกอบ ฉบับร่าง การเผยแพร่ และประวัติย้อนหลัง
- หลังบ้านแบ่งส่วน ลากเรียงบทเรียน สื่อ และชุดข้อสอบ พร้อมกำหนดรายการที่ต้องเรียนก่อน
- หลังบ้านเพิ่ม/แก้ไขชุดข้อสอบ เฉลย และนำเข้าข้อสอบ JSON / Excel
- ข้อสอบรองรับ `single_choice`, `multiple_choice`, `true_false`, `short_answer`
- Responsive รองรับมือถือ แท็บเล็ต และคอมพิวเตอร์

## การติดตั้งบน MAMP

1. เปิด MAMP ให้ MySQL ทำงาน
2. ตรวจค่าเชื่อมต่อใน `config/config.php`
   - ค่าเริ่มต้น: host `127.0.0.1`, port `8889`, user `root`, password `root`
3. เปิด `http://localhost:8888/sena_learning/install.php`
4. กดสร้างฐานข้อมูล
5. เปิดหน้าเรียนที่ `http://localhost:8888/sena_learning/index.php`

ถ้า Apache ของ MAMP ใช้ document root อื่น ให้ชี้ document root มาที่ `/Applications/MAMP/htdocs` หรือย้ายโฟลเดอร์นี้ไปยัง document root ที่ใช้งานอยู่

## หลังบ้าน

- ผู้ดูแลและผู้เรียนเข้าสู่ระบบที่ `auth/login.php` ระบบตรวจ `users.role` เมื่อเปิด `admin/index.php` หรือเส้นทางหลังบ้านอื่น
- ผู้ดูแลเดิมใช้ชื่อผู้ใช้และรหัสผ่านเดิมที่หน้ารวม ระบบย้ายบัญชีเดิมจาก `admin_users` เมื่อมีการเข้าสู่ระบบด้วยรหัสผ่านครั้งแรกหลังอัปเดต บัญชีที่ยังใช้รหัสตั้งต้นต้องตั้งรหัสใหม่จาก CLI ด้วย `php scripts/admin-role.php reset-legacy USERNAME` โดยส่งรหัสใหม่อย่างน้อย 8 ตัวอักษรผ่าน standard input
- สำหรับการติดตั้งใหม่ ให้สมัครบัญชีประชาชนทั่วไปก่อน แล้วกำหนดสิทธิ์ผู้ดูแลคนแรกด้วย `php scripts/admin-role.php grant ADMIN_EMAIL` ผู้ดูแลเพิ่มหรือถอนสิทธิ์บัญชีอื่นได้จากเมนู **จัดการผู้ใช้**
- เมนู **จัดการหน้าแรก** อยู่ที่ `admin/homepage.php` เลือกเทมเพลต ปรับส่วนประกอบและรูปแบบ แล้วตรวจในพรีวิว Desktop, Tablet หรือ Mobile การบันทึกฉบับร่างเก็บสถานะในหลังบ้าน การเผยแพร่นำสถานะที่กำลังแก้ไขขึ้นหน้าเรียน การย้อนกลับสร้างฉบับเผยแพร่ใหม่จากฉบับที่เคยเผยแพร่

## ตั้งค่า Google และ LINE Login

1. ตั้ง `SENA_LEARNING_APP_URL` เป็น URL จริงของระบบ โดย production ต้องใช้ HTTPS
2. คัดลอก `config/oauth.example.php` เป็น `config/oauth.php` และใส่ Client ID/Secret จริง ไฟล์ `oauth.php` ถูก ignore และห้าม commit
3. Google Cloud Console: เพิ่ม Authorized redirect URI เป็น
   `https://your-domain.example/sena_learning/auth/google_callback.php`
4. LINE Developers Console: สร้าง LINE Login channel, เพิ่ม Callback URL เป็น
   `https://your-domain.example/sena_learning/auth/line_callback.php` และ Publish channel ก่อนเปิดให้ประชาชนใช้
5. หากต้องการรับอีเมลจาก LINE ให้ยื่นขอ Email address permission ใน LINE Developers Console; หากไม่ได้รับสิทธิ์ ระบบยังสมัคร/เข้าสู่ระบบด้วย LINE user ID และชื่อโปรไฟล์ได้

สามารถใช้ environment variables แทนไฟล์ได้:

```text
SENA_LEARNING_GOOGLE_CLIENT_ID=...
SENA_LEARNING_GOOGLE_CLIENT_SECRET=...
SENA_LEARNING_GOOGLE_REDIRECT_URI=https://your-domain.example/sena_learning/auth/google_callback.php
SENA_LEARNING_LINE_CHANNEL_ID=...
SENA_LEARNING_LINE_CHANNEL_SECRET=...
SENA_LEARNING_LINE_REDIRECT_URI=https://your-domain.example/sena_learning/auth/line_callback.php
```

ปุ่มผู้ให้บริการจะแสดงเฉพาะรายที่กำหนดทั้ง ID และ Secret ครบแล้ว บัญชีที่กลับมาจาก Google/LINE จะเชื่อมกับบัญชีเดิมเฉพาะเมื่อมีอีเมลที่ผู้ให้บริการยืนยันและตรงกัน

## รูปแบบ JSON สำหรับนำเข้าข้อสอบ

```json
[
  {
    "type": "single_choice",
    "prompt": "ข้อใดคือจุดประสงค์ของแบบทดสอบทบทวน",
    "choices": ["วัดความรู้ตั้งต้น", "ออกเกียรติบัตรทันที"],
    "answers": ["วัดความรู้ตั้งต้น"],
    "explanation": "คำอธิบายเฉลย",
    "sort_order": 1
  },
  {
    "type": "multiple_choice",
    "prompt": "สื่อใดสามารถนำมาเป็นบทเรียนได้",
    "choices": ["ข้อความ HTML", "วิดีโอ", "Embed", "เฉพาะ PDF เท่านั้น"],
    "answers": ["ข้อความ HTML", "วิดีโอ", "Embed"],
    "sort_order": 2
  },
  {
    "type": "short_answer",
    "prompt": "พิมพ์คำว่า SENA",
    "choices": [],
    "answers": ["SENA", "sena"],
    "sort_order": 3
  }
]
```

## หมายเหตุสำหรับ production

ไฟล์ CSS และ JavaScript ที่คอมไพล์แล้วอยู่ใน `assets/` และให้บริการโดย PHP/Apache ได้ทันที เมื่อแก้คลาส Tailwind หรือไฟล์ TypeScript ให้รัน `npm ci` และ `npm run build` ก่อนนำไฟล์ขึ้นเซิร์ฟเวอร์

บัญชีฐานข้อมูลสำหรับอัปเกรดต้องมีสิทธิ์ `CREATE` และ `ALTER` สำหรับการสร้างตารางหน้าแรกและเพิ่มคอลัมน์สิทธิ์ในฐานข้อมูลเดิม

### Student API บน shared hosting

หาก production มี `config/private.php` ระบบจะโหลดไฟล์นี้ก่อนค่า MAMP ใน
`config/config.php` เสมอ ไฟล์ private จะไม่ถูก commit ขึ้น Git และต้องเก็บไว้บน
เซิร์ฟเวอร์เมื่อ deploy ระบบรอบถัดไป

การเข้าสู่ระบบนักศึกษา ศกร. ต้องอัปโหลด `config/student_api.php` ไปพร้อมระบบ
ไฟล์นี้เก็บ URL และ API key สำหรับเรียก `sena_care_school` จากฝั่ง server โดยไม่
ต้องตั้ง environment variable ใน nginx หรือ PHP-FPM
คัดลอก `config/student_api.example.php` เป็น `config/student_api.php` แล้วใส่ค่าจริงบนเครื่องหรือเซิร์ฟเวอร์เท่านั้น
ไฟล์ค่าจริงจะไม่ถูก commit ขึ้น Git เพื่อป้องกัน credential รั่วไหล

ตรวจหลังอัปโหลด:

```text
https://your-domain.example/sena_learning/config/student_api.php
```

ไฟล์ต้องมีอยู่และตอบ body ว่าง ห้ามแสดง API key ออกทาง browser ส่วน API key
ภายในไฟล์ต้องตรงกับ `STUDENT_API_KEY` หรือค่าใดค่าหนึ่งใน `STUDENT_API_KEYS`
ของเว็บ `sena_care_school`

### การเชื่อมต่อเข้าสู่ระบบนักศึกษากับ SDL School

ตั้งค่า `sdl_auth_url` และ `sdl_auth_token` ใน `config/student_api.php` หรือ environment variables `SENA_LEARNING_SDL_AUTH_URL` และ `SENA_LEARNING_SDL_AUTH_TOKEN` โดยใช้ token เฉพาะที่มีสิทธิ์ `student-data:read` และ `sena-learning:authenticate` สำหรับอำเภอที่ต้องการ API ใหม่ต้องติดตั้งใน SDL School ก่อนเปิดใช้ SENA Learning รุ่นนี้ เมื่อไม่มี token หรือระบบต้นทางขัดข้อง ระบบจะปฏิเสธการเข้าสู่ระบบนักศึกษาโดยไม่ย้อนกลับไปใช้ API เดิม

### Student login burst handling

Student login now uses atomic MySQL admission counters (per session10, normalized identifier5, IP1500 per minute) with HMAC-only identifiers and bounded expiry cleanup. Narrower limits are checked before shared-IP admission. Three nonblocking filesystem slots reserve PHP workers for the same-host SDL call; busy browsers retry with jitter for at most90seconds instead of holding PHP workers while waiting. Slot locks are released on every outcome or process exit. This policy targets large cohorts behind school NAT but does not establish immunity to distributed abuse. Session cookies use Secure on HTTPS, HttpOnly and SameSite=Lax.

SDL requires the matching deployment: a separate configurable `LEARNING_AUTH_RATE_LIMIT_PER_MINUTE` budget (default6000) and minimal student authentication lookup. Existing directory/export API budgets remain unchanged. `student_login_limits` is included in schema.sql and created idempotently on existing installs. Runtime locks are in ignored storage/runtime/login and must reside on a shared filesystem for a multi-node deployment. Neither tests of1000sequential requests nor these settings certify1000concurrent production users; verify production-equivalent staging under mixed course/quiz traffic and measure FPM/DB/resource limits before announcing capacity.
