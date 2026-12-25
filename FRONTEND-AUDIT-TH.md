# รายงานการตรวจสอบ Frontend เชิงลึก (COMPREHENSIVE FRONTEND AUDIT) — SENA Learning

**วันที่ตรวจสอบ:** 25 ธันวาคม 2026  
**ระบบที่ตรวจสอบ:** SENA Learning (`/Applications/MAMP/htdocs/sena_learning`)  
**ขอบเขตการตรวจสอบ:** ตรวจสอบซอร์สโค้ดทั้งโปรเจกต์ (ไฟล์ PHP, partial, CSS, TypeScript/JavaScript ทุกไฟล์) ร่วมกับการทดสอบขณะรันจริง (Runtime Inspection) บน Headless Google Chrome (`159.0.8154.113`) ครอบคลุม 14 ขนาดหน้าจอ, 5 โหมดจำลองพิเศษ และหน้าสาธารณะทั้งหมดที่เข้าถึงได้  
**รูปแบบการตรวจสอบ:** อ่านอย่างเดียว (Read-Only) — ไม่มีการแก้ไขซอร์สโค้ดของแอปพลิเคชันหรือเปลี่ยนแปลงข้อมูลจริงในฐานข้อมูล  
**ฉบับภาษาอังกฤษ:** `FRONTEND-AUDIT.md`

---

## 1. บทสรุปผู้บริหาร (Executive Summary)

SENA Learning เป็นเว็บแอปพลิเคชันจัดการเรียนรู้แบบ Server-Rendered ด้วย PHP/MySQL ร่วมกับ Tailwind CSS และ TypeScript ที่คอมไพล์ไว้ภายในโปรเจกต์ ฟีเจอร์รุ่นใหม่ล่าสุด (ระบบจัดการหน้าแรก 15 เทมเพลต, หน้าเข้าสู่ระบบโฉมใหม่, ศูนย์ช่วยเหลือ Help Center CMS, ฟอนต์ `Anuphan` แบบ Self-Host และไลบรารี Vendor ที่โฮสต์เอง) มีงานออกแบบและโครงสร้างที่ดี รวมถึงไม่พบข้อผิดพลาด JavaScript Console หรือ Syntax Error ของ PHP ในหน้าที่ทดสอบขณะรันจริง

อย่างไรก็ตาม ระบบ **ยังไม่พร้อมสำหรับการนำขึ้นใช้งานจริงรอบใหญ่ (Production Release)** จนกว่าจะแก้ไขปัญหาระดับวิกฤต (P0) และระดับสูง (P1) ที่ตรวจพบ โดยมีผลการตรวจรวม **3 ประเด็นวิกฤต (P0)**, **12 ประเด็นความสำคัญสูง (P1)**, **12 ประเด็นความสำคัญปานกลาง (P2)** และ **5 ประเด็นความสำคัญต่ำ (P3)** ดังนี้:

- **ประเด็นวิกฤตด้านความปลอดภัยและความถูกต้องของข้อมูล (P0):** ไฟล์ `install.php` เปิดเข้าถึงได้แบบสาธารณะโดยไม่มีการยืนยันตัวตน ไม่ล็อกเมื่อติดตั้งแล้ว และไม่มี CSRF Token (แถมแสดงชื่อ `DB_NAME` และรัน `sql/schema.sql` ได้ผ่าน POST); ไฟล์ `admin/lessons.php` ขาด CSRF Token ถึง **8 จาก 9** คำสั่ง POST (รวมคำสั่งลบถาวร) เช่นเดียวกับฟอร์มผู้เรียนใน `start.php`, `lesson.php`, `result.php`; และ `lesson.php` แสดงผล HTML/Embed ดิบโดยไม่กรองความปลอดภัย พร้อมลิงก์ที่ยังไม่ตรวจ URL Scheme (เสี่ยง `javascript:` XSS) และไม่ใส่ `noreferrer` ทั้งที่ URL มี Token ลับของรอบการเรียน
- **ปัญหา Responsive และการซูมหน้ารุนแรง (P1):** หน้าแรก (`index.php`) ในช่วงความกว้าง **701px–960px** — ซึ่งครอบคลุม **iPad แนวตั้ง (`768×1024`)**, **มือถือแนวนอน (`844×390`)** และ **การซูมเบราว์เซอร์ 200% บนจอ Desktop (`1440×900` → กว้าง `720px`)** — แถบหัวเว็บพังอย่างรุนแรง ชื่อแบรนด์ถูกตัด (`SENA Learnin`) และเมนูภาษาไทยทั้ง 4 ปุ่มแตกเรียงลงแนวตั้งทีละตัวอักษร
- **ปัญหาการเข้าถึง (Accessibility) และค่าคอนทราสต์เชิงระบบ (P1):** กฎ CSS `!important` แบบหว่านแหใน `assets/css/app.css:6006-6016` บังคับเส้นขอบช่องกรอกข้อมูลทั้งหมดให้จางมาก (`rgba(15,118,110,0.20)` คอนทราสต์ `1.33:1` บนพื้นสว่าง / `1.18:1` บนพื้นมืด) จนทำลายเส้นโฟกัสและเส้นขอบแจ้ง Error; `.skip-link:focus` ลบเส้นโฟกัสทิ้ง (`outline: 0`); ระบบลากวาง (Drag-and-Drop) ใน `admin/lessons.php` และตัวออกแบบเกียรติบัตร `admin/certificate_settings.php` ใช้งานด้วยคีย์บอร์ดหรือจอสัมผัสไม่ได้เลย; และปุ่ม/ข้อความสำคัญหลายจุดไม่ผ่านเกณฑ์ WCAG 2.2 AA (เช่น ปุ่มเข้าสู่ระบบ `#159750` = `3.77:1`, ข้อความ Placeholder = `2.54:1`)
- **ปัญหาความเสถียรของฟังก์ชันและประสิทธิภาพ (P1):** หน้า `result.php` แสดงคะแนน `100%` แม้ผู้เรียนยังไม่ได้ทำแบบทดสอบหลังเรียน; `certificate_renderer.php` มีจุดเสี่ยง `TypeError` ภายใต้ `strict_types=1` และแทนค่า `{{date}}` ด้วยวันที่ปัจจุบันแทนวันที่ออกเกียรติบัตรจริง; ระบบบันทึกความคืบหน้าวิดีโอใน `lesson.php` ไม่มี Timeout และไม่มีปุ่มลองใหม่เมื่อเน็ตหลุด; ภาพปกหลักสูตรขนาด **1.37 MB** ที่ไม่ได้ย่อขนาดทำให้ Slow 3G LCP พุ่งถึง **3,272 ms**; และหน้าอ่านคู่มือ Help Center โหลดไลบรารี PDF ล่วงหน้า **563 KB** ทุกครั้ง (รวมทั้งหน้า `951 KB`) ร่วมกับไฟล์ `app.css` ขนาด **193.4 KB** ที่มี CSS เก่าที่ไม่ได้ใช้งานแล้วราว ~30%
- **ความแตกแยกของระบบออกแบบ (P2):** พบระบบ Token/สี/ความโค้งที่แยกกันถึง **10 ระบบ** ทำให้หน้าเว็บดูเหมือนคนละเว็บไซต์เมื่อผู้ใช้กดข้ามหน้า เช่น `index.php` → `help.php` (แถบหัวเว็บเปลี่ยนจากขาวเรียบเป็นแถบไล่สีน้ำเงิน-เขียวอมเหลือง) หรือ `auth/login.php` → `auth/register.php` (ดีไซน์คนละยุคอย่างสิ้นเชิง)

**คะแนนคุณภาพในขอบเขตที่ตรวจสอบได้ (Evaluated-Scope Score):** **56.5 / 100** *(คะแนนเบื้องต้น — ครอบคลุมการตรวจซอร์สโค้ด 100% และการรันทดสอบจริงบน Chromium สำหรับหน้าสาธารณะ ส่วนหน้าหลังบ้านและหน้าผู้เรียนหลังเข้าสู่ระบบยังไม่ได้รันจับภาพหน้าจอจริงเนื่องจากไม่มีบัญชีทดสอบ — ดูรายละเอียดข้อจำกัดในหัวข้อ 7, 8 และ 24)*

---

## 2. ภาพรวมโปรเจกต์ (Project Overview)

### เทคโนโลยีและสถาปัตยกรรม
- **ฝั่งเซิร์ฟเวอร์:** PHP (`8.5.9` CLI ในเครื่อง, ใช้ `declare(strict_types=1)`) เชื่อมต่อ MySQL ผ่าน PDO (`config/database.php`)
- **สไตล์และ CSS:** Tailwind CSS v3.4.19 คอมไพล์แบบ Local 2 ชุด (`assets/css/site-utilities.css` 30.9 KB, `assets/css/homepage-utilities.css` 518 B) + ไฟล์ CSS เขียนเอง 9 ไฟล์ ได้แก่ `app.css` (198.1 KB / 8,970 บรรทัด), `homepage.css` (35.7 KB), `help-center.css` (28.7 KB), `homepage-builder.css` (18.5 KB), `admin-workspace.css` (16.2 KB), `help-center-admin.css` (10.2 KB), `course-form.css` (7.3 KB), `sign-in.css` (6.3 KB), และ `type.css` (1.5 KB)
- **สคริปต์ฝั่งเบราว์เซอร์:** TypeScript 5.9.3 (`strict: true`, `module: none`, ES2020) คอมไพล์ 6 โมดูลจาก `assets/ts/*.ts` → `assets/js/*.js`, ร่วมกับไฟล์ JS เดี่ยวที่ไม่มี TS (`assets/js/quiz-form.js`) และบล็อก `<script>` แบบฝังในไฟล์ PHP ขนาดใหญ่ (`lesson.php`, `admin/certificate_settings.php`, `admin/lessons.php`, `admin/index.php`, `admin/questions.php`, `includes/layout.php`, `auth/login.php`, `auth/register.php`)
- **ฟอนต์และไลบรารีเสริม:** ฟอนต์ `Anuphan` แบบ Variable WOFF2 โฮสต์เอง (`100–700`, ไทย/ละติน/เวียดนาม); Google Fonts ภายนอก (`Noto Sans Thai` ใน `layout.php`/`register.php`/`homepage_view.php` และฟอนต์ไทย 5 ตระกูลในหน้าเกียรติบัตร); ไลบรารี Vendor โฮสต์เองใน `assets/vendor/` (`html2canvas-1.4.1.min.js` 199 KB, `jspdf-2.5.1.umd.min.js` 364 KB, `qrcode-1.0.0.min.js` 20 KB)
- **กลุ่มเป้าหมายและเป้าหมายระบบ (อ้างอิง `CONTEXT.md` และ `README.md`):** ระบบจัดการเรียนรู้ออนไลน์ของ สกร.ระดับอำเภอเสนา รองรับนักศึกษา ศกร. (เข้าสู่ระบบด้วยเลขบัตรประชาชน 13 หลัก/รหัส G ผ่าน SDL School API) และประชาชนทั่วไป (อีเมล/Google/LINE หรือหลักสูตรสาธารณะกรอกชื่อ) มีระบบเรียงลำดับบทเรียน บังคับดูวิดีโอจบ ข้อสอบกลาง และออกเกียรติบัตรขนาด `1024×724` (PNG/PDF)
- **การแยกข้อกำหนดจากสมมติฐาน:** Dark Mode (`prefers-color-scheme: dark`) ไม่ได้ระบุไว้ในเอกสารว่าเป็นฟีเจอร์ที่ต้องมี จึงไม่หักคะแนนในส่วนนี้ และด้าน SEO ประเมินเฉพาะหน้าสาธารณะ (`index.php`, `help.php`) โดยไม่แนะนำให้จัดทำดัชนีหน้าส่วนตัวของผู้เรียนหรือหลังบ้าน

### รายการเส้นทางและองค์ประกอบหลัก (Inventory)
- **เส้นทางผู้เรียนและสาธารณะ (16 เส้นทาง):** `index.php`, `start.php`, `lesson.php`, `quiz.php`, `result.php`, `certificate.php`, `certificate_view.php`, `shared_quiz.php`, `help.php`, `help_asset.php`, `install.php`, `auth/login.php`, `auth/register.php`, `auth/profile.php`, `auth/do_login.php` / `skr_login.php` / `google_*` / `line_*` / `logout.php`
- **เส้นทางผู้ดูแลระบบ (15 เส้นทาง):** `admin/index.php`, `admin/homepage.php`, `admin/homepage_preview.php`, `admin/course_form.php`, `admin/tambon_courses.php`, `admin/lessons.php`, `admin/questions.php`, `admin/question_template.php`, `admin/attempts.php`, `admin/attempt_review.php`, `admin/users.php`, `admin/certificate_settings.php`, `admin/help_center.php`, `admin/login.php`, `admin/logout.php`
- **API (2 จุด):** `api/student_courses.php`, `api/overview.php`
- **Modals / Overlays / วิดเจ็ตโต้ตอบ:** Native `<dialog>` (`#help-learning-tour`, `[data-certificate-dialog]`, `#course-share-dialog`), ลิ้นชัก `<aside role="dialog">` (`admin/lessons.php`, `admin/questions.php`), `<details>` Popover/Accordion (`#admin-shell-account`, `[data-homepage-account]`, `[data-hc-popover]`, FAQ), เครื่องเล่นวิดีโอแบบล็อกการกรอ (`lesson.php`), ตัวจัดเรียงแบบลากวาง (`admin/lessons.php`, `admin/homepage.php`, `admin/certificate_settings.php`), ตัวแก้ไขข้อความ `contenteditable` (`admin/help_center.php`)
- **การเชื่อมต่อภายนอก:** Google Fonts, YouTube IFrame API, Google Drive/Docs Embed, Google/LINE OAuth, SDL School Auth API

---

## 3. ขอบเขตการตรวจสอบ (Audit Scope)

1. **การทดสอบขณะรันจริง (Live Server + Headless Chrome CDP):** ตรวจผลเรนเดอร์จริง, ค่า CSS ที่คำนวณแล้ว, ทดสอบ 14 ขนาดหน้าจอ (10 ขนาดมาตรฐาน + 4 ขนาดระหว่างกลาง/แนวนอน), ทดสอบ 5 โหมดพิเศษ (ซูม 200%, ลดแอนิเมชัน, Dark Mode, High Contrast, เน็ต Slow 3G), Network Waterfall, ค่า Web Vitals (FCP, LCP, CLS, TTFB), ตรวจ Console/Exception, ตรวจ WCAG 2.2 AA & Contrast, ทดสอบการกด `Tab`/`Escape` จริง, ทดสอบโต้ตอบคอมโพเนนต์ และตรวจ HTTP Security Headers
2. **การตรวจสอบซอร์สโค้ดทั้งหมด:** ตรวจไฟล์ PHP มากกว่า 33 ไฟล์, CSS 13 ไฟล์, TS 6 ไฟล์ + JS 7 ไฟล์, ไฟล์ตั้งค่า Build (`package.json`, `tsconfig.json`, `tailwind.*.cjs`) และรัน `php -l` กับ `tsc --noEmit`
3. **การรีวิวงานออกแบบ (Design Director Review):** ตรวจสอบภาพหน้าจอจริง (PNG) ทั้งมุมมอง Desktop, Tablet, Mobile, Landscape, ซูม 200%, Modal และหน้า Error

สิ่งที่อยู่นอกขอบเขต/ไม่สามารถทดสอบขณะรันจริงได้ระบุชัดเจนในหัวข้อที่ 24

---

## 4. สภาพแวดล้อมการทดสอบ (Testing Environment)

- **ระบบปฏิบัติการ:** macOS (Apple Silicon arm64)
- **เซิร์ฟเวอร์จำลองท้องถิ่น:** PHP `8.5.9` built-in server (`http://127.0.0.1:8018`) เชื่อมต่อ MAMP MySQL (`127.0.0.1:8889`, ฐานข้อมูล `sena_learning` มี 6 หลักสูตร [เผยแพร่ 3 หลักสูตร, มีภาพปก 1 หลักสูตร], 8 บทเรียน, 29 คำถาม, 12 ชุดข้อสอบ, 35 รอบเรียน, 6 ประวัติหน้าแรก และข้อมูล Help Center) โดยปิดเซิร์ฟเวอร์และ MySQL คืนทันทีหลังทดสอบเสร็จ
- **เบราว์เซอร์ทดสอบ:** Google Chrome `159.0.8154.113` (`--headless=new`) ควบคุมผ่าน Chrome DevTools Protocol (CDP) ด้วย Node.js `v26.8.1`
- **เครื่องมือตรวจโค้ด:** `php -l` ทุกไฟล์ PHP (**0 ข้อผิดพลาด**), `npx tsc --noEmit` (**0 ข้อผิดพลาด TypeScript**), สคริปต์วิเคราะห์ CSS/DOM/Contrast แบบอัตโนมัติ
- **หลักฐานที่บันทึกไว้:**
  - `frontend-audit/reports/runtime-audit.json` (514 KB)
  - `frontend-audit/reports/runtime-summary.txt` (77 KB)
  - `frontend-audit/reports/static-asset-metrics.json` (สถิติขนาดไฟล์ CSS/JS/Token/`!important`)
  - `frontend-audit/screenshots/` (ภาพจับหน้าจอ PNG จำนวน 35 ไฟล์)

---

## 5. หน้าและเส้นทางที่ทดสอบ (Tested Pages and Routes)

### ก. เส้นทางที่ทดสอบขณะรันจริง (Headless Chrome 159)
| เส้นทาง | สถานะที่ทดสอบ | HTTP Status | Console / JS Errors | โหลดไฟล์ย่อยล้มเหลว |
|---|---|---|---|---|
| `/index.php` | เทมเพลตที่เผยแพร่อยู่ (`dashboard`), 14 ขนาดจอ, 5 โหมดพิเศษ, ทัวร์แนะนำ | `200` | `0` | `0` |
| `/index.php?q=zzzznotfound` | สถานะค้นหาไม่พบหลักสูตร (Empty State) | `200` | `0` | `0` |
| `/auth/login.php` | แท็บอีเมล/ชื่อผู้ใช้ + Google OAuth, จอ 1440/375/320, ปุ่มสลับดูรหัสผ่าน | `200` | `0` | `0` |
| `/auth/login.php?tab=student` | แท็บนักศึกษา ศกร. (13 หลัก/รหัส G), จอ 1440/375, ทดสอบกรองตัวอักษร | `200` | `0` | `0` |
| `/auth/register.php` | หน้าสมัครสมาชิก, จอ 1440/375/320, ทดสอบแถบความแข็งแรงรหัสผ่าน | `200` | `0` | `0` |
| `/help.php` | หน้าหลักศูนย์ช่วยเหลือ, ปุ่มเปิด/ปิด FAQ ทั้งหมด, จอ 1440/768/375/320 | `200` | `0` | `0` |
| `/help.php?article=student-sign-in` | หน้าอ่านคู่มือ (1440/375) และฉบับพิมพ์ (`&print=1`) | `200` | `0` | `0` |
| `/help.php?article=nonexistent-audit-slug` | หน้า 404 ของศูนย์ช่วยเหลือ | `404` | `1` *(Log 404 ปกติ)* | `0` |
| `/certificate_view.php?code=INVALID-AUDIT-CODE` | หน้า 404 เมื่อรหัสเกียรติบัตรไม่ถูกต้อง (1440/375) | `404` | `1` *(Log 404 ปกติ)* | `0` |
| `/shared_quiz.php?share=INVALID-AUDIT-TOKEN` | หน้า 404 เมื่อลิงก์แชร์แบบทดสอบไม่ถูกต้อง | `404` | `1` *(Log 404 ปกติ)* | `0` |
| `/install.php` | หน้าติดตั้งฐานข้อมูล (ทดสอบ GET อ่านอย่างเดียว) | `200` | `0` | `0` |

### ข. การตรวจสิทธิ์การเข้าถึงและไฟล์ระบบ (HTTP Probe)
- เส้นทางหลังบ้าน `/admin/*.php` ทั้ง 9 หน้า: ตอบกลับ **`302 → /auth/login.php`** ครบทุกหน้า
- เส้นทางผู้เรียนที่ต้องมีสิทธิ์ (`/lesson.php`, `/quiz.php`, `/result.php`, `/certificate.php`): ตอบกลับ **`302 → index.php`**; `/auth/profile.php`: **`302 → login.php`**; `/start.php?course_id=2` (หลักสูตรสมาชิก): **`302 → auth/login.php`**
- `/api/student_courses.php?student_id=0000000000` (ไม่แนบ API Key): ตอบกลับ **`401` JSON**
- `/robots.txt` และ `/sitemap.xml`: **ไม่มีไฟล์อยู่ในโปรเจกต์** (เซิร์ฟเวอร์ PHP ในเครื่องจึง fallback ไปแสดง `index.php` `200` แทน)

### ค. เส้นทางที่ตรวจสอบจากซอร์สโค้ดเท่านั้น (ไม่ได้รันจับภาพจริง)
`start.php` (ฟอร์มกรอกชื่อสาธารณะ), `lesson.php`, `quiz.php`, `result.php`, `certificate.php`, `certificate_view.php` (ใบจริง), `shared_quiz.php` (ชุดจริง), `auth/profile.php`, และหน้าหลังบ้าน `admin/*.php` ทั้ง 13 หน้า

---

## 6. ขนาดหน้าจอที่ทดสอบ (Tested Viewports)

ทดสอบครบทุกขนาดบน `/index.php` (ร่วมกับ `1440×900`, `768×1024`, `375×812` และ `320×568` ในหน้าอื่น):

| ขนาดหน้าจอ / โหมด | แนว / ประเภท | `overflowX` | ผลการตรวจสอบ |
|---|---|---|---|
| `320 × 568` | มือถือเล็ก แนวตั้ง (Touch) | `0 px` | ไม่ล้นจอ แต่ชื่อแบรนด์ตัดลง 5 บรรทัด, กล่องสถิติ 3 คอลัมน์เบียดแน่น, เมนูล่าง `ความคืบ / หน้า` ขึ้น 2 บรรทัด, ปุ่ม Hero CTA หาย |
| `375 × 812` | มือถือมาตรฐาน แนวตั้ง (Touch) | `0 px` | ปุ่ม Hero CTA และปุ่มดูหลักสูตรถูกซ่อน; ปกแบบ Lazy ว่างเมื่ออยู่นอกจอ; หน้าคู่มือเอาแถบดาวน์โหลดไปไว้บนสุดเหนือเนื้อหา |
| `390 × 844` | มือถือรุ่นใหม่ แนวตั้ง (Touch) | `0 px` | การ์ดอ่านง่าย แต่ปุ่ม Hero CTA หาย และปุ่มบนหัวเว็บสูงเพียง `40px` (<44px) |
| `430 × 932` | มือถือจอใหญ่ แนวตั้ง (Touch) | `0 px` | ปุ่ม Hero CTA กลับมาแสดง (>420px); แถบเมนูล่างทำงานปกติ |
| `600 × 800` | ความกว้างระหว่างกลาง | `0 px` | ตารางหลักสูตรเปลี่ยนเป็น 2 คอลัมน์ได้เรียบร้อย |
| `768 × 1024` | แท็บเล็ต แนวตั้ง (Touch) | `0 px` | **ไม่ผ่าน (P1):** ชื่อ `SENA Learnin` ถูกตัดทับ และเมนูทั้ง 4 ปุ่มแตกเรียงแนวตั้งทีละตัวอักษร |
| `844 × 390` | มือถือ แนวนอน (Touch) | `0 px` | **ไม่ผ่าน (P1):** เมนูด้านบนตัดบรรทัดเป็น 2–3 แถว (`หน้า / เรีย / น`) ทำให้แถบหัวเว็บสูงเกินไป |
| `900 × 800` | ความกว้างระหว่างกลาง | `0 px` | กริด 12 คอลัมน์เริ่มทำงาน แต่แถบหัวเว็บยังแน่นมาก |
| `1024 × 768` | แท็บเล็ต แนวนอน | `0 px` | แถบหัวเว็บกลับมาเรียงแถวเดียวได้เรียบร้อย การ์ด 2 คอลัมน์สมดุล |
| `1120 × 800` | ความกว้างระหว่างกลาง | `0 px` | การ์ด 3 คอลัมน์แสดงผลได้ลงตัว |
| `1280 × 800` | โน้ตบุ๊ก | `0 px` | สัดส่วน Above-the-fold สมดุล |
| `1440 × 900` | เดสก์ท็อปมาตรฐาน | `0 px` | การจัดวางเรียบร้อย แต่ผู้เยี่ยมชมที่ยังไม่ล็อกอินต้องเจอ 4 กล่องสถิติ/ข้อมูลว่างรอบคลังหลักสูตร |
| `1920 × 1080` | Full HD | `0 px` | กึ่งกลาง `1360px` สมดุล มีพื้นที่หายใจเหมาะสม |
| `2560 × 1440` | จอกว้าง QHD | `0 px` | สัดส่วนคงที่ ไม่ยืดเละ |
| **ซูม 200% (`720×450 @ 2x`)** | ทดสอบ WCAG 1.4.10 Reflow | `0 px` | **ไม่ผ่าน (P1):** แถบหัวเว็บพังเหมือนจอ `768px` — ชื่อแบรนด์ถูกตัดและเมนูแตกเป็นแถวตั้งทีละตัวอักษร |
| `prefers-reduced-motion: reduce` | โหมดลดการเคลื่อนไหว | `0 px` | ปุ่มและแอนิเมชันจาก `help-center.css` บนหน้าแรกยังขยับอยู่ (เพราะหน้าแรกไม่ได้โหลด `app.css`) |
| `prefers-color-scheme: dark` | โหมดมืด | `0 px` | ไม่มีธีมมืด (คงสี `#f5f9f7` — อยู่นอกขอบเขต ไม่หักคะแนน) |
| `prefers-contrast: more` | โหมดคอนทราสต์สูง | `0 px` | ไม่มีการปรับเพิ่มคอนทราสต์ |
| Slow 3G (`400 kbps`, `400 ms`) | มือถือ `390×844` เน็ตช้า | `0 px` | **LCP ช้ามาก (`3,272 ms`)** จากภาพปกหลักสูตรขนาด 1.37 MB |

---

## 7. ความครอบคลุมการตรวจสอบ (Audit Coverage)

| ขอบเขต | ตรวจซอร์สโค้ด | ตรวจขณะรันจริง | หมายเหตุ |
|---|---|---|---|
| หน้าแรกสาธารณะ (`index.php`, `homepage_view.php`) | 100% | **100%** (14 จอ + 5 โหมด + ทัวร์/ค้นหา) | รันจริงบนเทมเพลต `dashboard` ที่เผยแพร่อยู่; อีก 14 เทมเพลตตรวจผ่าน CSS |
| ระบบเข้าสู่ระบบ/สมัครสมาชิก (`login.php`, `register.php`) | 100% | **100%** (Desktop/Mobile/320 + โต้ตอบ) | ทดสอบฝั่ง Client แบบไม่ส่งข้อมูลจริง |
| ศูนย์ช่วยเหลือ (`help.php`) | 100% | **95%** (หน้าหลัก, บทความ, พิมพ์, 404, FAQ) | ไม่กดดาวน์โหลดไฟล์ PDF จริงเพื่อไม่ให้สร้างไฟล์ตกค้าง |
| หน้า Error และระบบ (`certificate_view`, `shared_quiz`, `install`) | 100% | **100%** (สถานะ 404 + GET `install.php`) | เกียรติบัตรจริงและแบบทดสอบแชร์จริงตรวจจากซอร์สโค้ด |
| เส้นทางผู้เรียนหลังล็อกอิน (`start`, `lesson`, `result`, `certificate`, `profile`) | **100%** | **0%** (ตรวจเฉพาะ Redirect) | ทุกหลักสูตรที่เผยแพร่อยู่เป็นแบบ `login_required` และไม่มีบัญชีทดสอบ |
| เส้นทางผู้ดูแลระบบ (`admin/*.php` 13 หน้า) | **100%** | **0%** (ตรวจเฉพาะ Redirect) | ไม่ลัดข้ามระบบ Auth; ตรวจ HTML/CSS/JS/ความปลอดภัยครบทุกบรรทัด |
| ความเข้ากันได้ข้ามเบราว์เซอร์ | 100% (วิเคราะห์ API) | **Chromium 159 เท่านั้น** | ไม่ได้รันบน Firefox และ Safari/WebKit จริง |

---

## 8. คะแนนคุณภาพรวม (Overall Quality Score)

> **คะแนนถ่วงน้ำหนักในขอบเขตที่ตรวจสอบได้: `56.5 / 100`**  
> **คำชี้แจงเรื่องความครอบคลุม:** เนื่องจากยังไม่ได้รันจับภาพหน้าจอจริงในส่วนหลังเข้าสู่ระบบ (ผู้เรียนและผู้ดูแลระบบ) และยังไม่ได้ทดสอบบน Firefox/Safari จริง คะแนนนี้จึงสะท้อนเฉพาะ **ขอบเขตที่ตรวจสอบได้ (รันจริงหน้าสาธารณะ + ตรวจซอร์สโค้ดทั้งโปรเจกต์)** เท่านั้น การทดสอบหน้าหลังบ้านจริงอาจพบจุดต้องปรับปรุงเพิ่มเติม

| ระดับคะแนน | ช่วงคะแนน | สถานะ |
|---|---|---|
| พร้อมขึ้น Production | 85 – 100 | |
| ต้องปรับปรุงเฉพาะจุด | 70 – 84 | |
| **ต้องแก้ไขเชิงโครงสร้างก่อนใช้งานจริง** | **50 – 69** | **← ปัจจุบัน (`56.5 / 100`)** |
| ต้องปรับปรุงใหญ่ | 0 – 49 | |

---

## 9. ตารางคะแนนแยกตามหมวดหมู่ (Category Score Breakdown)

| หมวดหมู่ | คะแนนเต็ม | คะแนนที่ได้ | ฐานการประเมิน | สรุปเหตุผลการหักคะแนนพร้อมหลักฐาน |
|---|---:|---:|---|---|
| การออกแบบภาพ (Visual Design) | 15 | **10.5** | รันจริงสาธารณะ + ซอร์สทั้งหมด | -2.0 หน้าตาไม่เชื่อมโยงกันระหว่าง `index` vs `help`/`layout`, `login` vs `register`, `certificate_settings` ธีมมืด; -1.0 Footer ลอยกลางจอในหน้าสั้น; -0.5 เครดิตซ้ำ 3 ชั้นในหน้าคู่มือ; -0.5 กล่องข้อมูลว่าง 4 ส่วนและข้อความทดสอบบนหน้าแรก; -0.5 Modal ทัวร์เด้งบังหน้าแรกทันที |
| ตัวอักษรและระยะห่าง (Typography & Spacing) | 10 | **6.5** | รันจริงสาธารณะ + ซอร์สทั้งหมด | -1.0 ฟอนต์ `Anuphan` มีน้ำหนักสูงสุด `700` แต่โค้ดเรียก `750–900` กว่า 180 จุด; -1.0 `line-height` ภาษาไทยแคบ (`1.0–1.25`) + `line-clamp` + `letter-spacing`; -0.75 โหลด Google Fonts ซ้ำซ้อน + ฟอนต์สำรองไม่ตรงกัน 4 แบบ; -0.75 แบรนด์ตัด 5 บรรทัดที่ 320px และ Placeholder ถูกตัดบนมือถือ |
| ประสบการณ์ผู้ใช้และการนำทาง (UX & Navigation) | 10 | **6.0** | รันจริงสาธารณะ + ซอร์สทั้งหมด | -1.0 หน้า 404 ไร้ทางออก + ปุ่มสรุปผล `lesson.php:532` ลิงก์ผิดหน้า; -1.0 มือถือหน้าคู่มือเอาปุ่มโหลดขึ้นก่อนเนื้อหา + ซ่อนปุ่ม Hero CTA; -1.0 หน้าแรกผู้เยี่ยมชมถูกบล็อกด้วยทัวร์และกล่องว่าง + เมนูบนไฮไลต์ค้างที่ปุ่มแรก; -1.0 หลังบ้านเปลี่ยนหลักสูตรแล้วงานหาย/แก้ผู้ใช้แล้วล้างตัวกรอง/ไม่มี Undo |
| การรองรับหลายหน้าจอ (Responsive Design) | 10 | **5.0** | รันจริงสาธารณะ + ซอร์สทั้งหมด | -2.0 แถบหัวเว็บพังช่วง `701–960px` และซูม 200% (FE-004); -1.0 `overflow-x: hidden` บน `html, body` ทำลาย `position: sticky`; -1.0 เมนูมือถือหลังบ้าน 5 ปุ่มในกริด 4 ช่อง, ตารางเดสก์ท็อปล้น `1216px`, แคนวาสเกียรติบัตรตายตัว `1024px`; -1.0 ความแออัดที่ 320px และลิ้นชัก `100vh` |
| การเข้าถึง (Accessibility — WCAG 2.2 AA) | 10 | **4.5** | รันจริงสาธารณะ + ซอร์สทั้งหมด | -1.5 คอนทราสต์ไม่ผ่านหลายจุด (เส้นขอบช่องกรอก `1.33:1`, โฟกัส `1.30:1`, ปุ่มเข้าสู่ระบบ `3.77:1`, Placeholder `2.54:1`); -1.5 Drag-and-Drop และแคนวาสใช้คีย์บอร์ด/สัมผัสไม่ได้ + ลิ้นชักไม่ดักโฟกัส + `.skip-link` ไม่มีเส้นโฟกัส; -1.0 ขาด `<main>`/`label for` และใส่ `<details>` ใน `<label>`; -0.75 ขาด `aria-live`/ชื่อปุ่มไม่ตรงสถานะ; -0.75 ปุ่มเล็กกว่า `24px`/`44px` |
| ความถูกต้องของฟังก์ชัน (Functional Correctness) | 10 | **6.0** | รันจริงสาธารณะ + ซอร์สทั้งหมด | -1.0 `result.php` แสดง `100%` ทั้งที่ยังไม่สอบ; -1.0 `certificate_renderer.php` เสี่ยง `TypeError` และ `{{date}}` แสดงวันปัจจุบัน; -1.0 วิดีโอไม่มี Timeout/ปุ่มลองใหม่เมื่อเน็ตหลุด + `help-center.ts` เสี่ยงวนลูปไม่รู้จบ; -1.0 ตัววัดความแข็งแรงรหัสผ่าน `register.php` เพี้ยน + `quiz-form.js` เสี่ยง Crash |
| ประสิทธิภาพ (Performance) | 10 | **5.5** | รันจริงสาธารณะ + ซอร์สทั้งหมด | -1.5 ภาพปก `1.37 MB` ทำ Slow 3G LCP `3,272 ms`; -1.5 `app.css` `193 KB` (~30% ไม่ได้ใช้) + หน้าคู่มือโหลด PDF Libs ล่วงหน้า `563 KB`; -1.0 Inline JS ขนาดยักษ์ (`lesson.php` 1,269 บรรทัด), CSS/JS กลาง `<body>`, โหลด Google Fonts ซ้ำ; -0.5 Polling YouTube 250ms ค้างตลอด + ไฟล์ไม่ติด `?v=` |
| คุณภาพโค้ดและสถาปัตยกรรม (Code Quality) | 10 | **5.5** | ซอร์สทั้งหมด | -1.5 `app.css` 8,970 บรรทัด / `175 !important` / 121 คลาสตาย; -1.0 โค้ด JS/CSS ฝังใน PHP ขนาดใหญ่ + `quiz-form.js` ไม่ผ่าน TS; -1.0 Listener ซ้ำซ้อน (`layout.php` + `help-center.ts`), โค้ดซ้ำหลายจุด, ตัวแปร Global รั่ว 12 ตัวใน `homepage-builder.ts`; -1.0 `tailwind.config.cjs` ตกหล่น `help.php`/`*.ts`, ใช้ `execCommand()` ที่เลิกสนับสนุนแล้ว |
| ความสอดคล้องของระบบออกแบบ (Design System) | 5 | **2.0** | รันจริงสาธารณะ + ซอร์สทั้งหมด | -2.0 มี 10 ระบบ Token, สีเขียวหลัก 8+ ค่า, ชื่อ `--hc-*` ชนกัน, หน้า Auth และหน้าสาธารณะใช้ดีไซน์คนละชุด; -1.0 Breakpoint 16+ ค่าไม่เป็นมาตรฐาน และ `!important` ไปเปลี่ยนค่า `.rounded-lg`/`.rounded-xl` ของ Tailwind |
| แอนิเมชันและการโต้ตอบ (Motion & Interaction) | 5 | **3.5** | รันจริงสาธารณะ + ซอร์สทั้งหมด | -0.5 `help-center.css` ไม่ปิดแอนิเมชันเมื่อเปิด `prefers-reduced-motion` บนหน้าแรก; -0.5 ใช้ `window.prompt()`/`confirm()` และขาดระบบกันกดปุ่มซ้ำ; -0.5 `<dialog>` เกียรติบัตรปิดด้วยการคลิกพื้นหลังไม่ได้ และ `setPointerCapture` ไม่มี try/catch |
| SEO และความน่าเชื่อถือ (SEO & Reliability) | 5 | **1.5** | รันจริงสาธารณะ + ซอร์สทั้งหมด | -1.5 ช่องโหว่ความปลอดภัยระดับ P0/P1 (`install.php`, CSRF, raw HTML/XSS, CSS injection, Excel MIME); -1.0 ขาด Meta Description/OG/Canonical/`robots.txt`/`sitemap.xml` และขาด `noindex` ในหน้าเกียรติบัตรที่มีชื่อจริง; -1.0 ขาด HTTP Security Headers และวาง Token ไว้บน URL |
| **รวมทั้งหมด (ขอบเขตที่ตรวจสอบได้)** | **100** | **56.5** | **ซอร์ส 100% / รันจริง ~38% ของเส้นทาง** | *ส่วนหลังเข้าสู่ระบบและเบราว์เซอร์อื่นนอกเหนือจาก Chromium ระบุเป็นยังไม่ได้ทดสอบขณะรันจริง* |

---

## 10. ประเด็นระดับวิกฤต (Critical Findings — P0)

### [P0] FE-001 — เปิดหน้าติดตั้ง `install.php` เป็นสาธารณะโดยไม่มีการล็อกสิทธิ์ ไม่มี CSRF และเปิดเผยชื่อฐานข้อมูล

Category: Frontend Security & Reliability  
Location: `/install.php` (ฟอร์มติดตั้งและตัวจัดการ POST)  
Viewport: ทุกขนาดหน้าจอ  
File: `install.php:10-42`  
Evidence: การเรียก GET `http://127.0.0.1:8018/install.php` บนฐานข้อมูลที่ติดตั้งเสร็จแล้วคืนค่า HTTP `200` (`frontend-audit/screenshots/install-1440x900.png`) แสดงข้อความ `"ระบบจะสร้างฐานข้อมูล sena_learning และตารางที่จำเป็นตามค่าที่ตั้งใน config/config.php"` พร้อมปุ่ม POST `"สร้างฐานข้อมูล"`  
Observed behavior: ใครก็ได้ที่ไม่ได้เข้าสู่ระบบ (หรือเว็บไซต์ภายนอกผ่าน CSRF POST) สามารถสั่งรัน `db(false)->exec(file_get_contents(__DIR__ . '/sql/schema.sql'))` (`install.php:12`) และ `ensure_help_center_tables()` (`install.php:13`) ได้ทันที อีกทั้งบรรทัดที่ 26 เปิดเผย `DB_NAME` และบรรทัดที่ 38 แสดงข้อความ Exception ดิบจากฐานข้อมูล  
Expected behavior: เมื่อระบบติดตั้งแล้ว `install.php` ต้องคืนค่า `403`/`404` หรือบังคับใช้สิทธิ์ผ่าน CLI/Token เฉพาะ ส่วนช่วงก่อนติดตั้งต้องมี `csrf_token` และห้ามแสดงชื่อฐานข้อมูลหรือ Error SQL ดิบต่อสาธารณะ  
Steps to reproduce:  
1. เปิด `/install.php` ในโหมดไม่ระบุตัวตนบนระบบที่ติดตั้งแล้ว  
2. สังเกต HTTP `200`, ชื่อฐานข้อมูล `sena_learning` และฟอร์ม POST ที่ไม่มี `csrf_token`  
User impact: เปิดช่องให้บุคคลภายนอกสั่งรันคำสั่งสร้าง/แก้โครงสร้างฐานข้อมูลข้ามไซต์และเปิดเผยข้อมูลโครงสร้างภายในระบบ  
Root cause: `install.php` ไม่มีการเช็ก `database_ready()` เพื่อปิดตัวเองหลังติดตั้ง และไม่เรียก `require_valid_csrf_token()`  
Recommended fix: บล็อกการเข้าถึง `install.php` เมื่อ `database_ready()` เป็นจริง, เพิ่ม `csrf_token` + `require_valid_csrf_token()`, ซ่อน Exception ดิบเป็นข้อความทั่วไป และปรับ `sql/schema.sql` ให้ตรงกับ `DB_NAME`  
Estimated effort: S (1–2 ชั่วโมง)  
Acceptance criteria: GET/POST ไปยัง `/install.php` หลังติดตั้งแล้วคืนค่า `403`/`404`; การ POST ก่อนติดตั้งที่ไม่มี CSRF Token ถูกปฏิเสธ; ไม่แสดง `DB_NAME` หรือ SQL Error ต่อผู้ใช้ทั่วไป  
Confidence: สูง (ยืนยันทั้งขณะรันจริงและในซอร์สโค้ด)

---

### [P0] FE-002 — ขาดการป้องกัน CSRF ในคำสั่ง POST 8 จาก 9 คำสั่งของ `admin/lessons.php` และฟอร์มผู้เรียน

Category: Frontend Security & Reliability  
Location: `admin/lessons.php`, `start.php`, `lesson.php`, `result.php`, `mark_lesson.php`  
Viewport: ทุกขนาดหน้าจอ  
File: `admin/lessons.php:30-194, 282, 319, 329, 335, 372, 486-489, 615-618`; `start.php:50-75, 86-88`; `lesson.php:16-49, 338-341, 526-530, 736-750`; `result.php:23-30, 89-92`  
Evidence: ใน `admin/lessons.php` มีเพียงคำสั่ง `save_lesson` (`L129`, `L539`) เท่านั้นที่ตรวจและส่ง `csrf_token` ส่วนอีก 8 คำสั่ง (`reorder`, `save_section`, `delete_section`, `move_section`, `toggle_requirement`, `set_quiz_role`, `delete_item`, `place_quiz_set`) — ซึ่งรวมถึง `delete_section` (`L81-94`) และ `delete_item` (`L115-127` ที่ลบข้อมูลถาวร) — ไม่มี CSRF Token เลย เช่นเดียวกับฟอร์มใน `start.php`, `lesson.php` (`answer_quiz_set`, `complete_lesson`) และ `result.php` (`action=retake` ที่ล้างคำตอบหลังเรียน)  
Observed behavior: คำสั่งแก้ไขและลบข้อมูลยอมรับคำขอ POST โดยไม่ตรวจสอบโทเค็นป้องกัน CSRF  
Expected behavior: ทุกฟอร์ม POST และ AJAX Endpoint ที่เปลี่ยนแปลงข้อมูลต้องส่งและตรวจ `csrf_token` ผ่าน `require_valid_csrf_token()`  
Steps to reproduce:  
1. ตรวจสอบแท็ก `<form method="post">` ใน `admin/lessons.php` (เช่น บรรทัด 335, 486), `start.php:86`, `lesson.php:338, 526` และ `result.php:89`  
2. จะพบว่าไม่มีช่อง `<input type="hidden" name="csrf_token">` และฝั่ง PHP ไม่เรียก `require_valid_csrf_token()`  
User impact: ผู้ดูแลระบบที่ล็อกอินค้างไว้อาจถูกหน้าเว็บอันตรายสั่งลบบทเรียนหรือเรียงหลักสูตรใหม่โดยไม่รู้ตัว และผู้เรียนอาจถูกรีเซ็ตผลการสอบได้  
Root cause: มีการเพิ่ม CSRF เฉพาะในฟีเจอร์ใหม่และ `save_lesson` แต่ตกหล่นใน Handler เก่าของ `admin/lessons.php` และเส้นทางผู้เรียน  
Recommended fix: เพิ่ม `<input type="hidden" name="csrf_token">` ในทุกฟอร์ม POST (และส่ง `X-CSRF-Token` ใน `fetch` ของ `admin/lessons.php:615` กับ `mark_lesson.php`) พร้อมเรียก `require_valid_csrf_token()` ที่ต้นคำสั่ง POST ทุกตัว  
Estimated effort: M (3–5 ชั่วโมง)  
Acceptance criteria: คำขอ POST ที่ไม่มีหรือส่ง `csrf_token` ผิดต้องถูกปฏิเสธและไม่แก้ไขฐานข้อมูล  
Confidence: สูง (ยืนยันในซอร์สโค้ด)

---

### [P0] FE-003 — แสดงผล HTML/Embed ดิบโดยไม่กรอง, ไม่ตรวจ URL Scheme (`javascript:` XSS) และเสี่ยงรั่วไหล Attempt Token ผ่าน `Referer` ใน `lesson.php`

Category: Frontend Security & Reliability  
Location: หน้าแสดงบทเรียนผู้เรียน (`lesson.php`)  
Viewport: ทุกขนาดหน้าจอ  
File: `lesson.php:445, 464, 467`; `admin/lessons.php:131-140, 161-165`  
Evidence: `lesson.php:445` (`embed`) และ `lesson.php:467` (`html`) สั่ง `<?= $selected['content'] ?>` โดยตรงโดยไม่ผ่านฟังก์ชันกรอง HTML (ต่างจาก `help_sanitize_html()` ใน Help Center); `lesson.php:464` สร้าง `<a target="_blank" rel="noopener" href="<?= e($selected['content']) ?>">` โดย `admin/lessons.php:131-140` ไม่ตรวจว่าขึ้นต้นด้วย `http://`/`https://` และลิงก์ไม่ใส่ `noreferrer` ขณะที่ `lesson.php` ไม่ส่ง Header `Referrer-Policy` ทั้งที่ URL มี `token=<access_token>`  
Observed behavior: โค้ด `<script>` หรือ Event Handler ในเนื้อหาบทเรียนสามารถรันใน Origin ของระบบได้; บทเรียนประเภท `link` รับ `javascript:...` ได้; และการคลิกลิงก์ภายนอกเสี่ยงส่งค่า `token=` ใน URL หลุดออกไปใน HTTP `Referer`  
Expected behavior: เนื้อหา `html` ต้องผ่าน HTML Sanitizer แบบ Allowlist; `embed` ต้องจำกัดเฉพาะ iframe จากโดเมนที่อนุญาต; `link` ต้องบังคับเฉพาะ `http://`/`https://` และใช้ `rel="noopener noreferrer"` ร่วมกับ Header `Referrer-Policy: same-origin`  
Steps to reproduce:  
1. ตรวจ `admin/lessons.php:131-140, 161-165` และ `lesson.php:445, 464, 467`  
User impact: เสี่ยงช่องโหว่ Stored XSS ต่อผู้เรียนและผู้ดูแลระบบทุกคนที่เปิดดูบทเรียน (อาจถูกขโมย Session/Token) รวมถึงรั่วไหล Token ไปยังเว็บภายนอก  
Root cause: สมมติว่าเนื้อหาจากหลังบ้านปลอดภัยทั้งหมดและขาดการกำหนด `noreferrer` / `Referrer-Policy` เป็นมาตรฐานกลาง  
Recommended fix: ใช้ตัวกรอง DOMDocument Allowlist กับบทเรียน `html`, จำกัด `embed` เฉพาะ iframe ที่ปลอดภัย, ตรวจ `http(s)://` ทั้งตอนบันทึกและตอนแสดงผล `link`, เปลี่ยนเป็น `rel="noopener noreferrer"` และส่ง `Referrer-Policy: same-origin` ทุกหน้า  
Estimated effort: M (4–6 ชั่วโมง)  
Acceptance criteria: `<script>`/`onerror` ในบทเรียน `html` ถูกลบออก; URL ที่ไม่ใช่ `http(s)` ถูกปฏิเสธ; การคลิกลิงก์ภายนอกไม่ส่ง `Referer` ที่มี `token=`  
Confidence: สูง (ยืนยันในซอร์สโค้ด)

---

## 11. ประเด็นความสำคัญสูง (High-Priority Findings — P1)

### [P1] FE-004 — แถบหัวเว็บและเมนูด้านบนหน้าแรกแตกพังเป็นแนวตั้งในช่วงความกว้าง 701px–960px และเมื่อซูม 200%

Category: Responsive Design & Accessibility (WCAG 1.4.10 Reflow)  
Location: แถบหัวเว็บหน้าแรก (`.nh-header-inner`, `.nh-brand`, `.nh-nav-top`)  
Viewport: `768×1024`, `844×390` (แนวนอน), `720×450 @ 2x` (ซูม 200% บนจอ `1440×900`)  
File: `assets/css/homepage.css:21, 47-51, 101-104, 451-464`  
Evidence: ภาพหลักฐาน `frontend-audit/screenshots/index-768x1024-viewport.png`, `index-844x390-landscape.png` และ `index-zoom200-1440x900.png`  
Observed behavior: ช่วงความกว้าง `701px–960px` เมนูเดสก์ท็อป `.nh-nav-top` ยังไม่ถูกซ่อน ขณะที่ `.nh-page` ตั้งค่า `overflow-wrap: anywhere` (`L21`) และ `.nh-nav a` (`L102`) ไม่มี `white-space: nowrap` ทำให้คำภาษาไทยในเมนูทั้ง 4 ปุ่มแตกเรียงลงแนวตั้งทีละตัวอักษร (`ห/น้/า/เ/รี/ย/น`, `ห/ลั/ก/สู/ต/ร`, `คว/าม/คืบ/หน้/า`, `เกี/ย/ร/ติ/บั/ต/ร`), แถบหัวเว็บสูงขึ้นเป็น ~140px และชื่อแบรนด์ถูกตัดทับ (`SENA Learnin`)  
Expected behavior: ป้ายเมนูต้องไม่แตกทีละตัวอักษร ชื่อแบรนด์ไม่ถูกตัดทับ และควรสลับไปใช้เมนูล่าง/เมนูแบบกะทัดรัดก่อนที่พื้นที่ด้านบนจะเบียดชนกัน (ประมาณ `<= 960px–1020px`)  
Steps to reproduce:  
1. เปิด `/index.php` บน Chrome  
2. ปรับความกว้างเป็น `768×1024`, `844×390` หรือซูมเบราว์เซอร์ 200% บนหน้าต่าง `1440×900`  
User impact: ผู้ใช้ iPad แนวตั้ง มือถือแนวนอน และผู้มีสายตาเลือนรางที่ซูม 200% อ่านเมนูหลักแทบไม่ได้ (ไม่ผ่าน WCAG 1.4.10)  
Root cause: `.nh-header .nh-nav` ซ่อนที่ `@media (max-width: 700px)` (`L451, 463`) ช้าเกินไป ทำให้เกิดช่วงว่าง ~260px ที่เมนูเบียดกับแบรนด์และปุ่มด้านขวา  
Recommended fix: เพิ่ม `white-space: nowrap` ให้ `.nh-nav a`, ขยับ Breakpoint สลับเป็นแถบเมนูล่างจาก `700px` เป็น `960px` (หรือ `1023px`) และซ่อนคำบรรยายใต้แบรนด์ก่อนยอมให้ชื่อแบรนด์ถูกตัด  
Estimated effort: S (1–2 ชั่วโมง)  
Acceptance criteria: ไม่มีการตัดชื่อแบรนด์หรือการหักคำเมนูเป็นแนวตั้งในทุกความกว้างตั้งแต่ `320px–2560px` รวมถึง `768×1024`, `844×390` และซูม `200%`  
Confidence: สูง (พบจริงและมีภาพหน้าจอยืนยัน 3 ภาพ)

---

### [P1] FE-005 — กฎ `!important` คุมเส้นขอบ Input ใน `app.css` ทำลายคอนทราสต์ WCAG 1.4.11, เส้นโฟกัส และเส้นขอบแจ้ง Error

Category: Accessibility & CSS Architecture  
Location: ทุกฟอร์มที่โหลด `assets/css/app.css` (หน้าผู้เรียน, สมัครสมาชิก, ศูนย์ช่วยเหลือ และหลังบ้านทุกหน้า)  
Viewport: ทุกขนาดหน้าจอ  
File: `assets/css/app.css:6006-6037`  
Evidence: `app.css:6006-6016` บังคับ `border-color: rgba(15, 118, 110, 0.20) !important;` กับทุก `input`/`select`/`textarea` ได้ค่าคอนทราสต์เพียง **1.33:1** บนพื้นขาว และ **1.18:1** บนพื้นเข้ม (`admin/certificate_settings.php` — แทบมองไม่เห็น) ไม่ผ่าน WCAG 2.2 SC 1.4.11 (`>= 3.0:1`) อีกทั้งยังทับสีเส้นขอบ `:focus` และสีแดงแจ้งข้อผิดพลาด (`[aria-invalid="true"] { border-color: #e11d48 }` ที่ `app.css:7903`) ส่วน `L6018-6037` กำหนดเส้นโฟกัส `rgba(20,184,166,0.28)` ซึ่งได้คอนทราสต์เพียง **1.30:1**  
Observed behavior: ขอบช่องกรอกข้อมูลจางจนแยกไม่ออก และเมื่อช่องข้อมูลไม่ถูกต้องหรือกำลังโฟกัส สีขอบไม่เปลี่ยนตามที่ออกแบบไว้  
Expected behavior: เส้นขอบช่องกรอกต้องมีคอนทราสต์ `>= 3.0:1` (เช่น `#718d8b` ใน `homepage.css:227` ที่ได้ `3.57:1`) โดยไม่ใช้ `!important` เพื่อให้สถานะ `:focus` และ `[aria-invalid="true"]` ทำงานได้จริง  
Steps to reproduce:  
1. ตรวจ `<input>` ใดก็ได้ใน `/auth/register.php`, `/help.php` หรือ `/admin/*` ด้วย DevTools  
User impact: ผู้มีสายตาเลือนรางหรือดูจอในที่แสงจ้ามองไม่เห็นขอบเขตช่องกรอกและไม่รู้ว่าช่องใดกรอกผิด  
Root cause: ชุดสไตล์ทับซ้อน `"Modern UI refresh"` (`app.css:5922-6694`) ใช้ `!important` แบบหว่านแหกับแท็กฟอร์มทั่วระบบ  
Recommended fix: ลบบล็อก `border-color: ... !important` (`app.css:6006-6016`), ปรับสีเส้นขอบ Input ในทุกไฟล์ CSS ให้ได้คอนทราสต์ `>= 3.0:1` และปรับเส้นโฟกัสให้เป็นเส้นทึบคมชัด `2px–3px`  
Estimated effort: M (2–4 ชั่วโมง)  
Acceptance criteria: ช่องกรอกข้อมูลทุกหน้ามีคอนทราสต์ขอบ `>= 3.0:1` และเปลี่ยนสีขอบชัดเจนเมื่อโฟกัสหรือมี Error  
Confidence: สูง (ยืนยันจากโค้ดและการคำนวณคอนทราสต์)

---

### [P1] FE-006 — ไม่มีทางเลือกคีย์บอร์ดหรือจอสัมผัสสำหรับการจัดลำดับบทเรียน (`admin/lessons.php`) และแก้ไขแคนวาสเกียรติบัตร (`admin/certificate_settings.php`)

Category: Accessibility (WCAG 2.1.1 Keyboard & 2.5.7 Dragging Movements)  
Location: `admin/lessons.php` และ `admin/certificate_settings.php`  
Viewport: ทุกขนาดหน้าจอ (โดยเฉพาะผู้ใช้คีย์บอร์ดและแท็บเล็ต/มือถือ)  
File: `admin/lessons.php:306-307, 621-632`; `admin/certificate_settings.php:1228-1306`; `includes/certificate_renderer.php:42-52, 72-76`  
Evidence: `admin/lessons.php` ใช้ HTML5 `draggable="true"` และเมาส์ Event (`dragstart`/`dragover`/`dragend`) เพียงอย่างเดียว ไม่มีปุ่มเลื่อนขึ้น/ลงหรือเลือกย้ายส่วน ทำให้ใช้งานบนคีย์บอร์ดและเบราว์เซอร์มือถือไม่ได้ ส่วน `admin/certificate_settings.php` ใช้ `<div>` ที่ไม่มี `tabindex`/คีย์บอร์ดสำหรับองค์ประกอบบนแคนวาส, จุดย่อขยาย, จุดหมุน และปุ่มลบที่สร้างด้วย JS (`<div class="delete-badge">`, `L1247, 1297`)  
Observed behavior: ผู้ดูแลที่ใช้คีย์บอร์ดหรือแท็บเล็ตไม่สามารถจัดเรียงบทเรียนหรือเลือก/ขยับ/ลบองค์ประกอบเกียรติบัตรได้  
Expected behavior: ทุกการทำงานแบบลากวางต้องมีปุ่มคลิกหรือคีย์บอร์ดทดแทน (เช่นรูปแบบปุ่ม `↑`/`↓` พร้อม live region ที่ทำไว้ดีแล้วใน `admin/homepage.php:145-148`)  
Steps to reproduce:  
1. เปิด `admin/lessons.php` หรือ `admin/certificate_settings.php` แล้วลองใช้งานด้วยปุ่ม `Tab` และลูกศร (หรือลากด้วยนิ้วบนมือถือ)  
User impact: บล็อกการทำงานหลักของผู้ดูแลระบบที่ใช้คีย์บอร์ด เทคโนโลยีสิ่งอำนวยความสะดวก หรือแท็บเล็ต  
Root cause: พัฒนาปฏิสัมพันธ์ลากวางโดยพึ่งพาเมาส์เป็นหลัก  
Recommended fix: เพิ่มปุ่ม `↑`/`↓` และ Dropdown `"ย้ายไปส่วน..."` ใน `admin/lessons.php`; เพิ่ม `tabindex="0"`, การขยับด้วยปุ่มลูกศร, เปลี่ยนปุ่มลบเป็น `<button>` และเพิ่มช่องกรอกพิกัด X/Y/W/H ใน Inspector ของ `admin/certificate_settings.php`  
Estimated effort: L (1–2 วัน)  
Acceptance criteria: จัดลำดับบทเรียนและปรับแต่งเกียรติบัตรได้ครบทุกขั้นตอนด้วยคีย์บอร์ดหรือการแตะครั้งเดียวโดยไม่ต้องลาก  
Confidence: สูง (ยืนยันในซอร์สโค้ด)

---

### [P1] FE-007 — คอนทราสต์สีไม่ผ่านเกณฑ์ WCAG 2.2 AA ในปุ่มและข้อความสำคัญหลายจุด

Category: Accessibility (WCAG 1.4.3 Contrast Minimum)  
Location: แถบหัวเว็บสาธารณะ (`includes/layout.php`), `auth/register.php`, `admin/users.php`, `admin/attempts.php`, `admin/certificate_settings.php`, `includes/certificate_renderer.php`, Placeholder ของ Tailwind  
Viewport: ทุกขนาดหน้าจอ  
File: `includes/layout.php:216`; `auth/register.php:99, 155, 173`; `admin/users.php:544, 567`; `admin/certificate_settings.php:449, 458, 484`; `includes/certificate_renderer.php:229`; `assets/css/app.css:1471`; `assets/css/site-utilities.css`  
Evidence: ตรวจวัดจริงใน Chrome (`runtime-summary.txt:49, 61, 97, 113`) และคำนวณตามสูตร WCAG:  
- `includes/layout.php:216`: ปุ่ม `"เข้าสู่ระบบ"` สีขาวบน `bg-[#159750]` = **3.77:1** (ต้อง `>= 4.5:1`)  
- `auth/register.php:99, 173`: ดอกจัน `*` และคำว่า `"อ่อน"` (`text-red-500`) = **3.76:1**; `"ปานกลาง"` (`text-amber-500`) = **2.15:1**; `"แข็งแรง"` (`text-emerald-600`) = **3.77:1**; ข้อความท้ายหน้า `text-white/60` = **3.01:1**  
- Placeholder เริ่มต้นของ Tailwind (`#9ca3af` บน `#ffffff`) = **2.54:1**  
- `admin/users.php:544, 567`, `app.css:1471`, `certificate_renderer.php:229`: `text-slate-400` / `#94a3b8` บนพื้นขาว = **2.56:1**  
- `admin/certificate_settings.php:449, 458, 484`: `text-slate-500` บนพื้นเข้ม `slate-900/50` = **3.43:1–3.50:1** (ตัวอักษรเล็ก `11–12px`)  
Observed behavior: ปุ่มหลัก ข้อความแนะนำ และข้อความสถานะจางเกินมาตรฐาน AA  
Expected behavior: ข้อความขนาดปกติทั้งหมดต้องมีคอนทราสต์ `>= 4.5:1`  
Steps to reproduce:  
1. เปิด `/help.php` และ `/auth/register.php` แล้วใช้ตัวตรวจ Contrast ใน Chrome DevTools  
User impact: อ่านยากสำหรับผู้สูงอายุ ผู้มีสายตาเลือนราง หรือผู้ใช้งานกลางแจ้งบนมือถือ  
Root cause: ใช้เฉดสีสว่างโดยไม่ตรวจค่าคอนทราสต์กับพื้นหลัง  
Recommended fix: ปรับปุ่มเข้าสู่ระบบเป็น `#0d6c64` (`6.08:1`) หรือ `#0f7a3f` (`5.39:1`); เปลี่ยนข้อความสถานะใน `register.php` เป็น `red-700`/`amber-800`/`emerald-800` และลิงก์ท้ายหน้าเป็น `#ffffff`; ตั้งสี Placeholder เป็น `#526470` (`>= 5.8:1`); ปรับข้อความรองหลังบ้านเป็น `slate-600` (พื้นสว่าง) / `slate-300` (พื้นมืด)  
Estimated effort: S (2–3 ชั่วโมง)  
Acceptance criteria: ไม่มีข้อความใดมีคอนทราสต์ต่ำกว่า `4.5:1` (หรือ `3.0:1` สำหรับข้อความใหญ่)  
Confidence: สูง (ตรวจวัดจริงและคำนวณค่าสีแม่นยำ)

---

### [P1] FE-008 — ลบเส้นโฟกัสใน Skip Link/Select และลิ้นชักหลังบ้านขาดการดักโฟกัส (Focus Trap) / Role Dialog

Category: Accessibility (WCAG 2.4.7, 2.4.3, 4.1.2)  
Location: `.skip-link` ทั่วระบบ, โมดอลใน `admin/lessons.php`, ลิ้นชักใน `admin/questions.php`, ช่อง Select ใน `admin/certificate_settings.php`  
Viewport: ทุกขนาดหน้าจอ  
File: `assets/css/app.css:5974-5977`; `admin/lessons.php:362, 466`; `admin/questions.php:489-492`; `admin/certificate_settings.php:414, 434, 465, 508, 520, 604-617`  
Evidence: การกดปุ่ม `Tab` จริงบน `/help.php` (`runtime-summary.txt:285`) พบว่า Tab #1 (`a.skip-link`) ได้ค่า `outlineStyle: "none", outlineWidth: "0px", boxShadow: "none"` (จาก `app.css:5974`) ใน `admin/certificate_settings.php:508, 520` ใช้ `focus:outline-none` โดยไม่มีเส้นทดแทน ส่วน `<aside role="dialog">` ใน `admin/lessons.php:362, 466` ไม่มี Focus Trap และลิ้นชักใน `admin/questions.php:489` ไม่มีทั้ง `role="dialog"`, `aria-modal`, `Escape` และ Focus Trap  
Observed behavior: ผู้ใช้คีย์บอร์ดมองไม่เห็นเส้นโฟกัสเมื่อกด Tab ครั้งแรก และกด Tab หลุดออกจากลิ้นชักไปโดนปุ่มด้านหลังที่ถูกบังอยู่ได้  
Expected behavior: ทุกองค์ประกอบที่โฟกัสได้ต้องมีเส้น `:focus-visible` ชัดเจน และทุกโมดอล/ลิ้นชักควรใช้ `<dialog>` กับ `showModal()` (เหมือนที่ทำไว้ดีแล้วใน `admin/index.php:207`)  
Steps to reproduce:  
1. เปิด `/help.php` แล้วกด `Tab` 1 ครั้ง — สังเกตปุ่ม `"ข้ามไปยังเนื้อหา"` ไม่มีกรอบโฟกัส  
2. เปิดลิ้นชักสร้างชุดข้อสอบใน `admin/questions.php` แล้วกด `Tab` หรือ `Escape`  
User impact: ผู้ใช้คีย์บอร์ดและโปรแกรมอ่านหน้าจอหลงตำแหน่งและกดโดนปุ่มหลังฉากโดยไม่ตั้งใจ  
Root cause: การใช้ `outline: 0` / `focus:outline-none` และสร้างโมดอลด้วย `<aside>` แทน `<dialog>`  
Recommended fix: คืนเส้นโฟกัส `3px solid` ให้ `.skip-link:focus-visible`, เพิ่ม `focus-visible:ring` ใน `certificate_settings.php` และย้ายลิ้นชักของ `admin/lessons.php` กับ `admin/questions.php` ไปใช้ `<dialog>` + `showModal()`  
Estimated effort: M (4–6 ชั่วโมง)  
Acceptance criteria: ปุ่ม Skip Link แสดงเส้นโฟกัสชัดเจนทุกหน้า; โมดอลทุกตัวดักโฟกัส ปิดด้วย `Escape` และคืนโฟกัสให้ปุ่มต้นทาง  
Confidence: สูง (Skip-link ยืนยันด้วยการกด Tab จริงใน Chrome; หลังบ้านยืนยันในโค้ด)

---

### [P1] FE-009 — ช่องโหว่แทรก CSS/`data:` URI, จุดเสี่ยง `TypeError` และวันที่ `{{date}}` ผิดพลาดในตัวเรนเดอร์เกียรติบัตร

Category: Functional Correctness & Frontend Security  
Location: ตัวเรนเดอร์เกียรติบัตรกลาง (`includes/certificate_renderer.php`, `includes/helpers.php`)  
Viewport: ทุกขนาดหน้าจอ  
File: `includes/certificate_renderer.php:2, 18-37, 94-95, 108-257`; `includes/helpers.php:1124-1128, 1344, 3474-3476`; `admin/certificate_settings.php:640, 1291`  
Evidence:  
1. `clean_certificate_positions()` (`helpers.php:1124-1128`) รับค่าข้อความดิบสำหรับ `color`, `fontFamily`, `fontWeight`, `textAlign`, `src` แล้วต่อเข้า `style="..."` โดยตรง; `certificate_renderer_asset_url()` (`L18`) อนุญาต `data:` ทุกชนิด (รวม `data:image/svg+xml`); และ `admin/certificate_settings.php:1291` นำ `src` ใส่ `innerHTML` โดยตรง  
2. `certificate_renderer.php:94` เรียก `date('d/m/Y', strtotime((string) ($attempt['issued_at'] ?? 'now')))` ภายใต้ `strict_types=1` ซึ่งหาก `issued_at` เป็นสตริงว่าง `strtotime()` จะคืน `false` ทำให้ PHP 8 พังด้วย `TypeError`  
3. `certificate_text()` (`helpers.php:1344`) แทนที่ `{{date}}` ด้วย `date('d/m/Y')` (วันที่วันนี้) แทน `$attempt['issued_at']` ทำให้วันที่ในเนื้อความขัดแย้งกับวันที่ออกเกียรติบัตรด้านล่าง (`L231`)  
Observed behavior: เกียรติบัตรที่เปิดย้อนหลังในวันถัดไปจะเปลี่ยนวันที่ในข้อความรับรองเป็นวันปัจจุบัน, เสี่ยง Error Fatal เมื่อ `issued_at` ว่าง และเปิดช่องแทรก CSS/SVG ในข้อมูลตำแหน่ง  
Expected behavior: ตรวจค่าสี/ฟอนต์/น้ำหนัก/URL ด้วย Allowlist เข้มงวด, ป้องกันค่า `false` จาก `strtotime()` และใช้ `$attempt['issued_at']` สำหรับ `{{date}}`  
Steps to reproduce:  
1. ตรวจ `includes/certificate_renderer.php:18-37, 94-95` และ `includes/helpers.php:1124-1128, 1344`  
User impact: เอกสารเกียรติบัตรทางการแสดงวันที่ออกคลาดเคลื่อนเมื่อเปิดซ้ำวันอื่น และเสี่ยงต่อความผิดพลาด/ช่องโหว่จากข้อมูลเลย์เอาต์  
Root cause: ขาด Allowlist validation ใน `clean_certificate_positions()`, ไม่เช็กผล `strtotime()` และเรียก `date()` ตรง ๆ ใน `certificate_text()`  
Recommended fix: ตรวจ Regex สี Hex (`/^#[0-9a-f]{6}$/i`), Allowlist ฟอนต์/น้ำหนัก/ตำแหน่ง และอนุญาตเฉพาะภาพ Raster (`png`/`jpeg`/`webp`); ส่ง `$issueDate` เข้า `certificate_text()`; ตรวจ `$ts !== false` ก่อนเรียก `date()`; เปลี่ยน `innerHTML` ใน `certificate_settings.php:1291` เป็น `document.createElement`  
Estimated effort: M (3–4 ชั่วโมง)  
Acceptance criteria: เปิดเกียรติบัตรเก่าแล้ววันที่ในข้อความตรงกับ `issued_at`; `issued_at` ว่างไม่ทำให้พัง; ค่า CSS/SVG แปลกปลอมถูกตัดทิ้ง  
Confidence: สูง (ยืนยันในซอร์สโค้ด)

---

### [P1] FE-010 — หน้า `result.php` แสดงคะแนน `100%` ทั้งที่ผู้เรียนยังไม่ได้ทำแบบทดสอบหลังเรียน

Category: Functional Correctness  
Location: หน้าสรุปผลการเรียน (`result.php`)  
Viewport: ทุกขนาดหน้าจอ  
File: `result.php:37-41, 54, 71`  
Evidence: `$postPercent = ($postTotal !== null && $postTotal > 0 && $postScore !== null) ? round(($postScore / $postTotal) * 100, 2) : 100;`  
Observed behavior: หากผู้เรียนเปิดหน้า `result.php` ก่อนสอบหลังเรียน (`post_score = null`, `post_total = null`) หน้าเว็บจะแสดงข้อความ `"ยังไม่ผ่านเกณฑ์"` คู่กับ `"คะแนนแบบทดสอบหลังเรียน... คือ - หรือ 100%"` และแสดงเลข `100%` ในการ์ดคะแนน  
Expected behavior: หากยังไม่สอบหลังเรียน ควรพากลับไปหน้า `lesson.php` หรือแสดง `"-"` / `"ยังไม่ทำแบบทดสอบ"` ห้ามแสดง `100%`  
Steps to reproduce:  
1. เปิด `result.php?attempt=<id>&token=<token>` ของรอบเรียนที่สถานะยังเป็น `learning` (`post_score = null`)  
User impact: ทำให้ผู้เรียนสับสนว่าได้คะแนนเต็ม `100%` แต่ระบบแจ้งว่าสอบไม่ผ่าน  
Root cause: ค่าตั้งต้น `: 100` ที่ตั้งใจใช้กับหลักสูตรที่ไม่มีข้อสอบถูกนำมาใช้รวมกับกรณีที่ยังไม่ได้สอบด้วย  
Recommended fix: Redirect รอบเรียนที่ยังไม่จบกลับไป `lesson.php` และตั้งค่า `$postPercent = 100` เฉพาะกรณีที่หลักสูตรไม่มีชุดข้อสอบจริง ๆ เท่านั้น  
Estimated effort: S (1 ชั่วโมง)  
Acceptance criteria: การเปิด `result.php` ขณะ `post_score = null` จะไม่แสดง `100%` บนหน้าไม่ผ่านเกณฑ์อีกต่อไป  
Confidence: สูง (ยืนยันในซอร์สโค้ด)

---

### [P1] FE-011 — ระบบบันทึกวิดีโอ (`lesson.php`) ขาด Timeout/ปุ่มลองใหม่เมื่อเน็ตหลุด และตัวแบ่งหน้า PDF (`help-center.ts`) เสี่ยงวนลูปไม่รู้จบ

Category: Functional Correctness & Reliability  
Location: เครื่องเล่นวิดีโอ (`lesson.php`) และตัวสร้าง PDF คู่มือ (`assets/ts/help-center.ts`)  
Viewport: ทุกขนาดหน้าจอ  
File: `lesson.php:738-780, 919-960, 1460-1479, 1605-1608, 1667-1673`; `assets/ts/help-center.ts:198-203, 227-230`  
Evidence:  
1. `fetch()` ใน `markComplete()` (`L746`) และ `syncNow()` (`L936`) ไม่มี Timeout/`AbortController` หากเน็ตค้างสถานะ `completingLessons`/`inFlight` จะล็อกค้างถาวร  
2. เมื่อวิดีโอเล่นจบ `syncer.stop()` (`L1460, 1667`) ถูกเรียก **ก่อน** `markComplete()` สำเร็จ หากเน็ตหลุดตอนจบวิดีโอ ผู้เรียนจะเห็น Error แต่ **ไม่มีปุ่มลองส่งใหม่** และระบบ Sync หยุดทำงานถาวร ต้องดูวิดีโอซ้ำใหม่ทั้งหมด  
3. การโหลด `youtube.com/iframe_api` (`L1467-1479`) ไม่มี `onerror`/Timeout  
4. `help-center.ts:198-203, 227-230`: หาก `printable.offsetWidth === 0` ค่า `pageHeight` จะเป็น `0` ทำให้ `for (let start = 0; start < total;)` วนลูปไม่สิ้นสุดจนแท็บเบราว์เซอร์ค้าง  
Observed behavior: เน็ตมือถือ/โรงเรียนที่ไม่เสถียรอาจทำให้ผู้เรียนดูวิดีโอจบฟรีและบันทึกผลไม่ได้; กรณีพิเศษตอนส่งออก PDF คู่มืออาจทำเบราว์เซอร์ค้าง  
Expected behavior: ทุกคำขอ `fetch` มี Timeout, หยุด `syncer` หลังบันทึกสำเร็จเท่านั้น, แสดงปุ่ม `"ลองบันทึกอีกครั้ง"` เมื่อเน็ตขัดข้อง และดักเงื่อนไข `width <= 0 || pageHeight <= 0` ใน `pageCuts()`  
Steps to reproduce:  
1. ตรวจ `lesson.php:738-780, 1460, 1667` และ `assets/ts/help-center.ts:198-203, 227-230`  
User impact: ผู้เรียนเสียเวลาดูวิดีโอซ้ำเมื่อสัญญาณเน็ตสะดุดตอนท้ายคลิป  
Root cause: ขาด Request Timeout, สั่งหยุด Sync เร็วเกินไป และขาด Guard ค่า `0` ใน `pageCuts()`  
Recommended fix: ใส่ `AbortController` Timeout 15 วินาที, ย้าย `syncer.stop()` เข้าไปหลัง `response.ok`, เพิ่มปุ่มลองส่งใหม่เมื่อล้มเหลว, เพิ่ม `onerror` ให้สคริปต์ YouTube และเพิ่ม `if (width <= 0 || pageHeight <= 0) throw new Error(...)` ใน `help-center.ts`  
Estimated effort: M (4–6 ชั่วโมง)  
Acceptance criteria: จำลองเน็ตหลุดตอนวิดีโอจบแล้วกดปุ่มลองส่งใหม่สำเร็จ; คำขอค้างยกเลิกอัตโนมัติใน 15 วินาที; `pageCuts(el, 0)` ไม่ค้าง  
Confidence: สูง (ยืนยันในซอร์สโค้ด)

---

### [P1] FE-012 — ไฟล์ภาพและ CSS หนักเกินจำเป็น: ภาพปก LCP ขนาด 1.37 MB (Slow 3G `3,272 ms`), `app.css` 193 KB และหน้าคู่มือโหลดไลบรารี PDF ล่วงหน้า 563 KB

Category: Performance  
Location: ภาพปกหลักสูตร `index.php`, `includes/layout.php`, `help.php`  
Viewport: ทุกขนาดหน้าจอ (กระทบหนักสุดบนมือถือและเน็ต 3G/4G)  
File: `includes/homepage_view.php:333-345, 558-560`; `assets/css/app.css` (198,072 B / 8,970 บรรทัด); `help.php:304-307`  
Evidence: ข้อมูล Network Waterfall จริง (`runtime-summary.txt:24, 75, 121, 127` และ `static-asset-metrics.json`):  
- ภาพปก `/storage/uploads/course-covers/course-2-cover-...webp` มีขนาด **1.37 MB (`1,366,406` ไบต์)** ความละเอียด `1672×941 px` แต่แสดงจริงเพียง `397×223` (Desktop) และ `313×176` (Mobile) — พิกเซลเกินความจำเป็น **17.7–28.5 เท่า**  
- `homepage_view.php:559` ใส่ `fetchpriority="high"` ให้เฉพาะ `$index === 0` (ซึ่งไม่มีภาพปก) แต่ภาพปกจริงในการ์ดที่ 2 กลับติด `loading="lazy"` บน Slow 3G (`390×844`) ทำให้ LCP พุ่งถึง **3,272 ms** (เกณฑ์ช้า `> 2,500 ms`)  
- `app.css` ขนาด **198.1 KB** (ยังไม่ Minify, มี **121 คลาสตาย** ราว ~30%) โหลดคู่กับ `site-utilities.css` (30.9 KB) และ `help-center.css` (28.7 KB) รวม **257.7 KB CSS**  
- `help.php:305-306` โหลด `html2canvas` (198.7 KB) + `jsPDF` (364.5 KB) = **563.2 KB** ทุกครั้งที่เปิดอ่านคู่มือ (รวมหน้าละ **951.4 KB**) แม้ผู้ใช้ไม่ได้กดดาวน์โหลด PDF  
Observed behavior: กินดาต้ามือถือสูงและหน้าแรกโหลดช้ากว่า 3 วินาทีบนเน็ตความเร็วต่ำ  
Expected behavior: ย่อขนาดและบีบอัดภาพปกตอนอัปโหลด (`<= 960px` WebP `< 80 KB`), ให้ `fetchpriority="high"` กับภาพปกจริงใบแรก, โหลด `html2canvas`/`jsPDF` แบบ Lazy เฉพาะตอนคลิกปุ่ม PDF (เหมือน `certificate-export.ts`), และตัด CSS ตายพร้อม Minify `app.css`  
Steps to reproduce:  
1. เปิด `/index.php` ด้วยโหมด Slow 3G และตรวจขนาดไฟล์ในแท็บ Network  
2. เปิด `/help.php?article=student-sign-in` และดูไฟล์ JS ที่ดาวน์โหลดอัตโนมัติ  
User impact: นักศึกษาในพื้นที่ห่างไกลที่ใช้เน็ตมือถือโหลดหน้าช้าและเปลืองดาต้า  
Root cause: ไม่มีระบบย่อ/บีบอัดภาพฝั่งเซิร์ฟเวอร์ตอนอัปโหลด, เช็ก LCP ด้วย `$index === 0` ตรง ๆ, ฝังแท็ก `<script>` แบบโหลดทันทีใน `help.php` และเขียน CSS ทับซ้อนสะสมใน `app.css`  
Recommended fix: เพิ่มการย่อขนาดภาพปกใน `save_course_cover_upload()`, ให้ Priority แก่การ์ดแรกที่มีภาพจริง, เปลี่ยน PDF ใน `help-center.ts` เป็น Dynamic Lazy-Load และลบ CSS เก่า + Minify `app.css`  
Estimated effort: M–L (1–2 วัน)  
Acceptance criteria: ภาพปก `< 100 KB`; JS หน้าคู่มือลดลง `~563 KB`; `app.css` เล็กลงต่ำกว่า `100 KB`; Slow 3G LCP `< 2,500 ms`  
Confidence: สูง (วัดจริงด้วย Chrome CDP Network & PerformanceObserver)

---

### [P1] FE-013 — ขาด Landmark หลัก, `<label>` ไม่ผูกกับ Input, ซ้อน `<details>` ใน `<label>`, ARIA ไม่ถูกต้อง และขาด `aria-live`

Category: Accessibility (WCAG 1.3.1, 4.1.2, 4.1.3)  
Location: `auth/register.php`, `auth/login.php`, `includes/layout.php`, `lesson.php`, `admin/certificate_settings.php`, `admin/course_form.php`, `admin/lessons.php`, `assets/js/quiz-form.js`  
Viewport: ทุกขนาดหน้าจอ  
File: `auth/register.php:71-156`; `auth/login.php:35-36`; `includes/layout.php:140, 160`; `lesson.php:114, 139, 167-173, 208, 486-524, 1136-1150`; `admin/certificate_settings.php:395, 430, 464-542`; `admin/course_form.php:212, 227`; `admin/lessons.php:331-335`; `assets/js/quiz-form.js:7, 26-29, 60-62`  
Evidence:  
- `auth/register.php` ไม่มี `<main>`, `<header>`, `<footer>` และไม่มี Skip Link; `auth/login.php` ไม่มี Skip Link  
- `includes/layout.php:140`: `<nav class="site-header-nav">` ไม่มี `aria-label`; บรรทัด 160 ไอคอน `<svg>` ไม่มี `aria-hidden="true"`  
- `admin/certificate_settings.php:464-542`: `<label>` ในแผง Inspector ทั้ง 8 ตัว **ไม่มี `for="..."`** และหัวข้อกระโดดจาก `<h1>` ไป `<h3>` ข้าม `<h2>`  
- `admin/course_form.php:212, 227`: วาง `<details class="hc-tooltip">` ซ้อนข้างใน `<label for="...">` (ผิดโครงสร้าง HTML5 และทำให้คลิก Tooltip แล้วไปโฟกัส Input)  
- `lesson.php`: วาง `<h1>` เดียวของหน้าไว้ใน `<aside>` ที่ไม่มี `aria-label` (`L167-173`); ใส่ `aria-disabled="true"` บน `<div>` (`L208`); กล่องแจ้งสถานะวิดีโอ/เวลานับถอยหลัง Google Drive ไม่มี `aria-live` (`L486-524`); ปุ่มเล่น/เต็มจอใช้ `aria-label` คงที่ขัดแย้งกับข้อความปุ่มที่เปลี่ยนตามสถานะ (`L114, 139, 1136-1150`)  
- `admin/lessons.php:331-335`: ปุ่มไอคอนแก้ไข/ข้อสอบ/ลบมีแค่ `title` ไม่มี `aria-label`  
- `assets/js/quiz-form.js:60-62`: เขียนทับ `[role="alert"]` ทุกครั้งที่พิมพ์หนึ่งตัวอักษร ทำให้โปรแกรมอ่านหน้าจออ่านแจ้งเตือนซ้ำรัว ๆ และทับ `aria-describedby` เดิม (`L26, 29`)  
Observed behavior: ผู้ใช้โปรแกรมอ่านหน้าจอข้ามส่วนเนื้อหาไม่ได้ ไม่รู้ว่าช่องกรอกชื่ออะไร ไม่ได้รับแจ้งเตือนเมื่อวิดีโอล็อก และได้ยินชื่อปุ่มผิดจากสถานะจริง  
Expected behavior: ทุกหน้ามี `<main>` และ Skip Link ครบถ้วน, `<label for>` ผูกกับ Input ทุกช่อง, แยก Tooltip ออกจาก `<label>`/`<h*>`, ใส่ `aria-live` ให้สถานะวิดีโอ และปรับชื่อปุ่มตามสถานะ  
Steps to reproduce:  
1. ดูผลตรวจ Landmark ของ `/auth/register.php` และ `/help.php` ใน `runtime-audit.json`  
2. ตรวจ `admin/certificate_settings.php:464-542`, `admin/course_form.php:212` และ `lesson.php:114-208, 486-524`  
User impact: ลดความสามารถในการเข้าถึงอย่างมีนัยสำคัญสำหรับผู้พิการทางสายตา  
Root cause: การพัฒนาแต่ละหน้าแยกกันโดยไม่มีคอมโพเนนต์มาตรฐานและการตรวจ HTML/a11y อัตโนมัติ  
Recommended fix: ครอบ `<main>` และเพิ่ม Skip Link ใน `register.php`/`login.php`; เพิ่ม `aria-label` ให้ `<nav>` และปุ่มไอคอน; ผูก `for`/`id` และเพิ่ม `<h2>` ใน `certificate_settings.php`; ย้าย `render_help_tooltip()` ออกมานอก `<label>`/`<h*>`; เพิ่ม `aria-live="polite"` ใน `lesson.php` และลดการอัปเดต `role="alert"` ซ้ำใน `quiz-form.js`  
Estimated effort: M (6–8 ชั่วโมง)  
Acceptance criteria: ไม่พบ Input ไร้ Label, ไม่พบ `<details>` ซ้อนใน `<label>`, ไม่ข้ามระดับ Heading และทุกหน้ามี `<main>` 1 แห่ง  
Confidence: สูง (ยืนยันทั้งใน Chrome CDP และซอร์สโค้ด)

---

### [P1] FE-014 — ปัญหา Responsive หลังบ้าน: เมนูมือถือ 5 ปุ่มในกริด 4 ช่อง, ตารางเดสก์ท็อปล้นความกว้างกรอบ และแคนวาสเกียรติบัตรตายตัว `1024×724`

Category: Responsive Design  
Location: แถบหัวเว็บหลังบ้าน (`admin-workspace.css`), `admin/attempts.php`, `admin/users.php`, `admin/certificate_settings.php`  
Viewport: มือถือ `<= 660px`, แท็บเล็ต `< 1072px` และเดสก์ท็อป `1280px–1920px`  
File: `includes/layout.php:48-52`; `assets/css/admin-workspace.css:331-334`; `assets/css/app.css:1419, 1638`; `admin/attempts.php:337, 557`; `admin/users.php:295, 516`; `admin/certificate_settings.php:138-139, 392, 657`  
Evidence:  
1. `includes/layout.php:48-52` แสดงเมนูแอดมิน **5** รายการ แต่ `admin-workspace.css:333` กำหนด `grid-template-columns: repeat(4, minmax(0, 1fr))` ที่ `<= 660px` ทำให้ปุ่มที่ 5 (`"ศูนย์ช่วยเหลือ"`) ตกลงบรรทัดที่ 2 จนความสูงหัวเว็บเกิน `--aw-head-offset: 124px`  
2. ตารางใน `admin/attempts.php` และ `admin/users.php` อยู่ในกรอบ `max-w-7xl` (`1280px - 64px padding = 1216px`) แต่ `app.css:1419` (`.attempt-table-all { min-width: 1240px }`) และ `L1638` (`.admin-user-list-table { min-width: 1280px }`) กว้างกว่ากรอบ ทำให้เกิด Scrollbar แนวนอนตลอดเวลาแม้บนจอ `1920×1080` และกรอบ `.overflow-x-auto` ไม่มี `tabindex="0"` สำหรับเลื่อนด้วยคีย์บอร์ด  
3. `admin/certificate_settings.php:138-139` ล็อก `.a4-canvas` ไว้ `1024px × 724px !important` โดยไม่มีตัวซูม/ย่อให้พอดีจอ  
Observed behavior: เมนูมือถือหลังบ้านแหว่งเป็น 2 แถว, ตารางเดสก์ท็อปต้องเลื่อนซ้ายขวาโดยไม่จำเป็น และหน้าจอออกแบบเกียรติบัตรโดนตัดขอบบนจอเล็กกว่า `1072px`  
Expected behavior: เมนูมือถือรองรับ 5 ปุ่มในแถวเดียวหรือเลื่อนแนวนอน, ตารางพอดีกรอบเดสก์ท็อปและเลื่อนด้วยคีย์บอร์ดได้, และหน้าออกแบบเกียรติบัตรย่อขนาดแสดงผลตามจอได้โดยไม่เปลี่ยนพิกัดส่งออก `1024×724`  
Steps to reproduce:  
1. เทียบ `includes/layout.php:48-52` กับ `admin-workspace.css:333`  
2. เทียบ `max-w-7xl` (`1216px`) กับ `app.css:1419, 1638`  
User impact: ใช้งานหลังบ้านลำบากบนโน้ตบุ๊กจอเล็ก แท็บเล็ต และมือถือ  
Root cause: เพิ่มเมนูศูนย์ช่วยเหลือโดยไม่ได้ปรับกริด 4 ช่องเดิม, กำหนด `min-width` ตารางเกินกรอบ และไม่มี Wrapper ย่อสเกลแคนวาส  
Recommended fix: ปรับ `.admin-shell-nav` มือถือเป็น `repeat(5, minmax(0, 1fr))` หรือแถบเลื่อนแนวนอน; ปรับ `min-width` ตาราง `<= 1120px` พร้อมเพิ่ม `tabindex="0" role="region"`; เพิ่มตัวปรับสเกลแคนวาสใน `admin/certificate_settings.php`  
Estimated effort: M (4–6 ชั่วโมง)  
Acceptance criteria: แถบหัวเว็บแอดมินบนมือถือไม่ตกบรรทัด; ตาราง `users.php`/`attempts.php` ไม่ต้องเลื่อนแนวนอนที่ `1440px`; แคนวาสเกียรติบัตรเห็นครบทั้งใบที่ `1024px`  
Confidence: สูง (ยืนยันด้วยตัวเลขในซอร์สโค้ด; รอตรวจภาพจริงเมื่อมีบัญชีแอดมิน)

---

### [P1] FE-015 — การนำเข้าข้อสอบ Excel ตรวจแค่นามสกุลไฟล์โดยไม่ตรวจ MIME Type และขนาดไฟล์

Category: Frontend Security & Reliability (Upload Boundary)  
Location: `admin/questions.php` (ตัวจัดการอัปโหลด Excel)  
Viewport: ทุกขนาดหน้าจอ  
File: `admin/questions.php:102-110`  
Evidence: `admin/questions.php:106` ตรวจเพียงนามสกุลไฟล์ `pathinfo(..., PATHINFO_EXTENSION) !== 'xlsx'` ไม่มีทั้ง `mime_content_type()` และไม่มีขีดจำกัดขนาดไฟล์ (ต่างจาก `uploaded_quiz_json()` ที่บรรทัด 150–174 ซึ่งตรวจครบทั้ง 2 MB และ MIME) ขัดกับกฎใน `SKILL.md`  
Observed behavior: ไฟล์ประเภทอื่นที่เปลี่ยนนามสกุลเป็น `.xlsx` หรือไฟล์ขนาดมหึมาสามารถถูกส่งเข้า `ZipArchive` ได้โดยตรง  
Expected behavior: ตรวจ MIME จริงผ่าน `mime_content_type()` และจำกัดขนาดไฟล์สูงสุด (เช่น 5 MB) ก่อนเปิดอ่าน  
Steps to reproduce:  
1. เปรียบเทียบ `admin/questions.php:102-110` กับ `150-174`  
User impact: เสี่ยง Parser พังหรือใช้หน่วยความจำเซิร์ฟเวอร์เกินพิกัด  
Root cause: ตกหล่นการเพิ่ม MIME/Size Check ในฝั่ง Excel  
Recommended fix: เพิ่มการตรวจ `error`, จำกัดขนาด `<= 5 MB` และตรวจ MIME จริงของไฟล์ XLSX/ZIP ก่อนประมวลผล  
Estimated effort: S (1 ชั่วโมง)  
Acceptance criteria: ไฟล์ปลอมที่เปลี่ยนชื่อเป็น `.xlsx` และไฟล์เกินขนาดถูกปฏิเสธพร้อมข้อความแจ้งเตือนชัดเจน  
Confidence: สูง (ยืนยันในซอร์สโค้ด)

---

## 12. ประเด็นความสำคัญปานกลาง (Medium-Priority Findings — P2)

### [P2] FE-016 — ระบบออกแบบแตกแยกออกเป็น 10 ชุด Token ที่ไม่สอดคล้องกัน และหน้าเว็บหลักใช้เปลือก (Shell) คนละแบบ

Category: Visual Design & Design System Consistency  
Location: หน้าแรก (`homepage_view.php`) vs หน้าอื่น (`layout.php`), หน้าล็อกอิน (`auth/login.php`) vs สมัครสมาชิก (`auth/register.php`), หลังบ้าน (`certificate_settings.php`, `homepage.php`, `help_center.php`)  
Viewport: ทุกขนาดหน้าจอ  
File: `assets/css/homepage.css:2-22`; `assets/css/app.css:5923-5941, 6456-6500`; `assets/css/sign-in.css:1-13`; `assets/css/admin-workspace.css:1-13`; `assets/css/homepage-builder.css:1-12`; `assets/css/help-center.css:9-26`; `assets/css/help-center-admin.css:1-13`; `assets/css/course-form.css:1-13`; `auth/register.php:63-83`; `admin/certificate_settings.php:120-388`  
Evidence: เห็นได้ชัดเจนจากภาพ `index-1440x900-full.png` เทียบกับ `help-index-1440x900-full.png` และ `login-general-1440x900.png` เทียบกับ `register-1440x900.png` — สีเขียว Teal หลักของแบรนด์มีมากกว่า **8 ค่า Hex** (`#0F766E`, `#086354`, `#0b6b60`, `#0b675e`, `#096759`, `#0b645a`, `#006b63`, `#0e665e`, `#0a6159`); `help-center.css` กับ `help-center-admin.css` ใช้ชื่อตัวแปร `--hc-*` ซ้ำกันแต่ค่าสีไม่ตรงกัน; และ `app.css:5992-6004` ไปเขียนทับ `.rounded-lg`/`.rounded-xl` ของ Tailwind ด้วย `!important`  
Observed behavior: กดจากหน้าแรกเข้าศูนย์ช่วยเหลือแล้วแถบหัว/ท้ายเว็บเปลี่ยนเป็นแถบไล่สีน้ำเงิน-เขียวอมเหลือง; กดจากหน้าล็อกอินไปสมัครสมาชิกแล้วหน้าตาเปลี่ยนไปเหมือนคนละเว็บ; หน้าออกแบบเกียรติบัตรเป็นสีมืดใต้หัวเว็บสีสว่าง  
Expected behavior: ใช้ไฟล์ Token กลาง (`tokens.css`) ร่วมกันทั้งระบบ, ปรับ `auth/register.php` ให้ใช้ `sign-in.css` เดียวกับหน้าล็อกอิน และปรับหัว/ท้ายเว็บใน `layout.php` ให้กลมกลืนกับหน้าแรก  
Steps to reproduce:  
1. เปิด `/index.php` แล้วกด `"วิธีใช้งาน"`  
2. เปิด `/auth/login.php` แล้วกด `"สมัครสมาชิก"`  
User impact: ลดความน่าเชื่อถือและความรู้สึกเป็นระบบเดียวกันของแบรนด์  
Root cause: ฟีเจอร์ใหม่สร้าง CSS แยกของตัวเองโดยไม่ได้ย้ายหน้าเก่าและยังไม่มีไฟล์ Token กลาง  
Recommended fix: สร้าง `assets/css/tokens.css`, ย้าย `auth/register.php` มาใช้ `sign-in.css`, ปรับหัว/ท้ายเว็บ `layout.php` ให้เข้าชุดกับ `homepage.css` และยุบ Breakpoint เหลือ 4 ระดับมาตรฐาน  
Estimated effort: L (2–4 วัน)  
Acceptance criteria: หัว/ท้ายเว็บ, สีหลัก, ขอบช่องกรอก และความโค้งมนสอดคล้องกันทั้งหน้าแรก, ศูนย์ช่วยเหลือ, ล็อกอิน และสมัครสมาชิก  
Confidence: สูง (ยืนยันด้วยภาพหน้าจอและซอร์สโค้ด)

---

### [P2] FE-017 — แถบท้ายเว็บ (Footer) ลอยอยู่กลางจอในหน้าสั้น และหน้า 404 ไม่มีปุ่มนำทางกลับ (Dead End)

Category: Visual Design & UX/Navigation  
Location: `includes/layout.php`, `certificate_view.php`, `shared_quiz.php`, `install.php`  
Viewport: Desktop (`1280×800`, `1440×900`, `1920×1080`, `2560×1440`)  
File: `includes/layout.php:126, 226, 255`; `certificate_view.php:16-30`; `shared_quiz.php:18-32`  
Evidence: ภาพ `certificate-404-1440x900.png`, `shared-quiz-404-1440x900.png` และ `install-1440x900.png`  
Observed behavior: `<body>` ไม่มี `flex flex-col` และ `<main>` ไม่มี `flex-1` ทำให้ในหน้าที่มีเนื้อหาน้อย แถบ Footer สีเข้มลอยคาดอยู่กลางจอและเหลือพื้นที่ว่างด้านล่างเกือบครึ่งจอ อีกทั้งหน้า 404 ของ `certificate_view.php` และ `shared_quiz.php` ไม่มีปุ่มกลับหน้าแรกเลย  
Expected behavior: Footer ต้องชิดขอบล่างของหน้าจอเสมอ และทุกหน้า 404 ต้องมีปุ่มนำทางกลับหน้าแรก/ศูนย์ช่วยเหลือ  
Steps to reproduce:  
1. เปิด `/certificate_view.php?code=INVALID` ที่ความละเอียด `1440×900`  
User impact: ดูเหมือนหน้าเว็บยังทำไม่เสร็จ และผู้ใช้ที่สแกน QR ผิดพลาดติดทางตัน  
Root cause: ขาด Flexbox sticky-footer ใน `layout.php` และลืมใส่ลิงก์กลับในหน้า 404  
Recommended fix: เพิ่ม `flex flex-col` ที่ `<body>` (`layout.php:126`), เพิ่ม `flex-1` ที่ `<main>` (`layout.php:226`) และเพิ่มปุ่ม `"กลับหน้าเรียน"` ใน `certificate_view.php:25` กับ `shared_quiz.php:27`  
Estimated effort: S (30–60 นาที)  
Acceptance criteria: Footer ติดขอบล่างเสมอในหน้าสั้น และทุกหน้า 404 มีปุ่มกลับชัดเจน  
Confidence: สูง (ยืนยันด้วยภาพหน้าจอ 3 ภาพ)

---

### [P2] FE-018 — ปัญหา Typography ภาษาไทย: เพดานน้ำหนักฟอนต์ `Anuphan` (`100–700`), `line-height` แคบเสี่ยงตัดสระ, `letter-spacing` และโหลด Google Fonts ซ้ำซ้อน

Category: Typography & Performance  
Location: `type.css`, `layout.php`, `register.php`, `homepage.css`, `help-center.css`, `admin-workspace.css`, `sign-in.css`, `app.css`  
Viewport: ทุกขนาดหน้าจอ  
File: `assets/css/type.css:6, 16, 26, 36`; `includes/layout.php:116-118`; `auth/register.php:64-66`; `assets/css/homepage.css:50, 90, 182-190, 247`; `assets/css/help-center.css:108-109, 124-125, 663`; `assets/css/admin-workspace.css:151, 200, 248, 334`; `assets/css/app.css`  
Evidence: `type.css` ระบุน้ำหนัก `100 700` เท่านั้น แต่ CSS และคลาส `font-extrabold`/`font-black` เรียกน้ำหนัก `750/800/900` กว่า 180 จุด (เกิด Faux-Bold); `help-center.css:663` บังคับ `line-height: 1 !important` กับเมนูภาษาไทย; `homepage.css:182-190` ใช้ `line-height: 1.23` คู่ `-webkit-line-clamp: 2; overflow: hidden`; และมีการใช้ `letter-spacing` ไม่เป็นศูนย์กับหัวข้อไทยกว่า 20 จุด ขณะเดียวกัน `layout.php:118` และ `register.php:66` ยังโหลด Google Fonts `Noto Sans Thai` ทั้งที่ `Anuphan` ถูกใช้เป็นฟอนต์หลักอยู่แล้ว  
Observed behavior: ตัวอักษรหนาภาษาไทยอาจเกิดการปั้นหนาจำลอง (Faux-Bold), เสี่ยงตัดสระบน/วรรณยุกต์/สระล่างในบรรทัดที่ถูก Clamp และเปลืองการเชื่อมต่อ Google Fonts ภายนอก  
Expected behavior: ใช้ `font-weight <= 700` ให้ตรงกับฟอนต์จริง, ใช้ `line-height >= 1.35` สำหรับหัวข้อไทยและ `>= 1.55` สำหรับเนื้อความ, ตั้ง `letter-spacing: 0` กับข้อความภาษาไทย และเลิกโหลด Google Fonts ในหน้าที่ไม่ได้เลือกใช้ `Noto Sans Thai`  
Steps to reproduce:  
1. ตรวจ `type.css` เทียบกับค่า `fontWeight: 800` และแท็บ Network ใน `/help.php`  
User impact: ลดความคมชัดของตัวอักษรไทย เสี่ยงสระแหว่ง และพึ่งพา Third-party CDN โดยไม่จำเป็น  
Root cause: นำค่า `font-extrabold` / `line-height` / `letter-spacing` แบบอักษรละตินมาใช้กับภาษาไทย  
Recommended fix: ปรับหัวข้อหนาเป็น `700`, ยก `line-height` ภาษาไทยเป็น `>= 1.35` (ลบ `line-height: 1 !important`), รีเซ็ต `letter-spacing: 0` และนำลิงก์ Google Fonts ที่ไม่ได้ใช้ออกจาก `layout.php`/`register.php`  
Estimated effort: M (3–4 ชั่วโมง)  
Acceptance criteria: ไม่มีข้อความไทยที่มี `line-height < 1.3` หรือ `letter-spacing != 0` และไม่โหลด Google Fonts เกินจำเป็น  
Confidence: สูง (ยืนยันทั้งขณะรันจริงและในซอร์สโค้ด)

---

### [P2] FE-019 — ปัญหา UX บนมือถือ: หน้าคู่มือเอาปุ่มดาวน์โหลดขึ้นก่อนเนื้อหา, หน้าแรกซ่อนปุ่ม Hero CTA และความแออัดที่ 320px

Category: Responsive Design & UX  
Location: หน้าอ่านคู่มือ (`help-center.css`) และหน้าแรกมือถือ (`homepage.css`)  
Viewport: `320×568`, `375×812`, `390×844`  
File: `assets/css/help-center.css:845-851`; `assets/css/homepage.css:204, 466, 475, 480, 483`  
Evidence: ภาพ `help-article-375x812-viewport.png`, `index-375x812-full.png` และ `index-320x568-viewport.png`  
Observed behavior:  
1. `help-center.css:849` ตั้ง `.hc-reader-side { grid-row: 1; }` ที่ `<= 680px` ทำให้การ์ด `"ดาวน์โหลด PDF"` เด้งขึ้นไปบังด้านบนก่อนหัวข้อบทความ (และสลับลำดับการมองเห็นกับลำดับ DOM/Tab)  
2. `homepage.css:483, 475` สั่ง `display: none` ปุ่ม `"สำรวจหลักสูตร"` ใน Hero และปุ่ม `"ดูหลักสูตร"` ในกล่องเรียนต่อบนมือถือ  
3. ที่ `320×568` หัวเว็บตัดลง 5 บรรทัด (`L480`), กล่องสถิติ 3 คอลัมน์เบียดข้อความลง 3 บรรทัด (`L204`) และเมนูล่าง `"ความคืบหน้า"` แตกเป็น 2 บรรทัด (`ความคืบ / หน้า`)  
Expected behavior: หน้าคู่มือมือถือต้องแสดงหัวข้อและเนื้อหาก่อนแล้วค่อยวางปุ่มดาวน์โหลดด้านล่าง; หน้าแรกมือถือควรคงปุ่ม Hero CTA ไว้; และจอ `320px` ควรซ่อนคำบรรยายใต้แบรนด์พร้อมปรับกริดสถิติและขนาดตัวอักษรเมนูล่างให้พอดี  
Steps to reproduce:  
1. เปิด `/help.php?article=student-sign-in` ที่ `375×812`  
2. เปิด `/index.php` ที่ `320×568` และ `375×812`  
User impact: ผู้ใช้มือถือต้องเลื่อนผ่านกล่องดาวน์โหลดก่อนอ่านเนื้อหา และใช้งานบนมือถือจอเล็กได้ไม่สบายตา  
Root cause: การตั้งค่า `grid-row: 1`, `display: none` และตาราง 3 คอลัมน์แบบคงที่บนมือถือ  
Recommended fix: ลบ `grid-row: 1` ออกจาก `.hc-reader-side`; แสดง `.nh-welcome-action` บนมือถือ; ที่ `<= 360px` ซ่อนสโลแกนใต้แบรนด์ ปรับ `.nh-nav-bottom a` ให้ไม่ตัดบรรทัด และปรับ `.nh-stats-list` ให้ไม่เบียดแน่น  
Estimated effort: S (2–3 ชั่วโมง)  
Acceptance criteria: มือถือหน้าคู่มือเห็น `<h1>` ทันที; Hero มือถือมี CTA; จอ `320px` หัวเว็บสูงไม่เกิน 2 บรรทัดและเมนูล่างเรียงบรรทัดเดียว  
Confidence: สูง (ยืนยันด้วยภาพหน้าจอ 3 ภาพ)

---

### [P2] FE-020 — การใช้ `html, body { overflow-x: hidden }` ปกปิดการล้นจอและทำให้ `position: sticky` ใช้งานไม่ได้

Category: Responsive Design & CSS Architecture  
Location: `assets/css/app.css`  
Viewport: ทุกขนาดหน้าจอ  
File: `assets/css/app.css:6-10`; `assets/css/admin-workspace.css:12`; `assets/css/help-center.css:486-487`  
Evidence: `app.css:6-10` กำหนด `html, body { max-width: 100%; overflow-x: hidden; }` แม้ `admin-workspace.css:12` จะพยายามแก้เฉพาะ `body.admin-area { overflow-x: clip; }` แต่ `html` และ `body.public-area` ยังติด `overflow-x: hidden` อยู่ ส่งผลให้องค์ประกอบ `position: sticky` (เช่น `.hc-reader-side` ที่ `help-center.css:486-487`) ไม่ติดค้างตามการเลื่อนหน้า  
Observed behavior: แถบเครื่องมือด้านข้างแบบ Sticky ไม่เลื่อนตามผู้อ่านบนหน้าสาธารณะ และปิดบังปัญหาองค์ประกอบล้นขอบจริง  
Expected behavior: เปลี่ยนไปใช้ `overflow-x: clip` เฉพาะจุดที่จำเป็นและแก้ปัญหาการล้นที่ตัวคอมโพเนนต์ต้นเหตุ  
Steps to reproduce:  
1. เปิดบทความคู่มือยาว ๆ ที่ `1440×900` แล้วเลื่อนลงเพื่อตรวจพฤติกรรม Sticky ของ `.hc-reader-side`  
User impact: ปุ่มดาวน์โหลด/นำทางไม่ติดตามผู้ใช้ขณะอ่านเนื้อหายาว  
Root cause: กฎกันล้นแบบหว่านแหที่บรรทัดต้น ๆ ของ `app.css`  
Recommended fix: เปลี่ยน `overflow-x: hidden` ที่ `app.css:6-10` เป็น `overflow-x: clip`  
Estimated effort: S (1 ชั่วโมง)  
Acceptance criteria: `.hc-reader-side` และ Header แบบ Sticky ทำงานถูกต้องโดยไม่มีการล้นแนวนอน  
Confidence: สูง (ยืนยันในซอร์สโค้ด)

---

### [P2] FE-021 — สคริปต์ Inline ขนาดยักษ์ในไฟล์ PHP, `quiz-form.js` เสี่ยงพังเมื่อขาด Element, ตัวแปร Global รั่ว และ Event Listener ซ้ำซ้อน

Category: Code Quality & Component Architecture  
Location: `lesson.php`, `admin/certificate_settings.php`, `admin/lessons.php`, `assets/js/quiz-form.js`, `assets/ts/homepage-builder.ts`, `includes/layout.php` + `assets/ts/help-center.ts`  
Viewport: ทุกขนาดหน้าจอ  
File: `lesson.php:539-1807` (1,269 บรรทัด); `admin/certificate_settings.php:120-388, 667-1552` (CSS 268 + JS 886 บรรทัด); `admin/lessons.php:609-982` (374 บรรทัด); `assets/js/quiz-form.js:3-7, 44, 63`; `assets/ts/homepage-builder.ts:1-12`; `includes/layout.php:303-315` vs `assets/ts/help-center.ts:119-138`  
Evidence: มีโค้ด JS/CSS ฝังตรงในไฟล์ PHP กว่า **2,600 บรรทัด** (เบราว์เซอร์แคชแยกไม่ได้และไม่ผ่าน TypeScript); `quiz-form.js` ไม่เช็ก Null ของ `notice`/`list`; `homepage-builder.ts` ประกาศ `const` 12 ตัวใน Global Scope; `layout.php` และ `help-center.ts` ผูก Global `click`/`Escape` Listener สำหรับ `details[data-hc-popover]` ซ้ำกัน 2 รอบบน `help.php`; และโค้ด QR/PDF Export ถูกเขียนซ้ำ 2–3 ชุด  
Observed behavior: โหลดโค้ดเดิมซ้ำทุกครั้งที่เปิดหน้า, รัน Listener ซ้ำซ้อน และดูแลรักษายาก  
Expected behavior: แยก Inline JS ขนาดใหญ่ออกเป็นโมดูล `assets/ts/` ที่ครอบ IIFE, แปลง `quiz-form.js` เป็น Strict TS พร้อม Null Guard และยุบรวม Utility ที่ซ้ำซ้อน  
Steps to reproduce:  
1. ตรวจไฟล์ตามเลขบรรทัดที่ระบุข้างต้น  
User impact: เพิ่มขนาด HTML ต่อคำขอ (`~51 KB` บน `lesson.php` แม้ไม่ใช่บทเรียนวิดีโอ) และเพิ่มความเสี่ยงเกิดบั๊กจากการแก้โค้ดไม่ครบทุกชุด  
Root cause: วิวัฒนาการจากสคริปต์ฝังใน PHP ยุคแรกมาสู่โมดูล TypeScript โดยยังไม่ได้ย้ายไฟล์เก่า  
Recommended fix: ครอบ IIFE ใน `homepage-builder.ts`, ลบ Listener ซ้ำใน `help-center.ts` หรือ `layout.php`, ย้าย `quiz-form.js` เป็น `assets/ts/quiz-form.ts` และทยอยแยกสคริปต์ `lesson.php`/`certificate_settings.php` ออกเป็นไฟล์ TS  
Estimated effort: L (2–4 วัน)  
Acceptance criteria: ไม่มี Listener ซ้ำซ้อน, `quiz-form` ผ่าน `tsc --strict` และ `lesson.php` โหลดสคริปต์วิดีโอเฉพาะบทเรียนที่เป็นวิดีโอ/Drive เท่านั้น  
Confidence: สูง (ยืนยันในซอร์สโค้ด)

---

### [P2] FE-022 — ตัววัดความแข็งแรงรหัสผ่าน (`register.php`) ให้ข้อมูลคลาดเคลื่อน, ลิงก์สรุปผล `lesson.php:532` ผิดหน้า และขาดระบบป้องกันการกดส่งฟอร์มซ้ำ

Category: Functional Correctness & UI States  
Location: `auth/register.php`, `lesson.php`, `result.php`, `auth/profile.php`, `assets/js/quiz-form.js`, `assets/ts/help-center-editor.ts`, `assets/ts/course-cover-preview.ts`  
Viewport: ทุกขนาดหน้าจอ  
File: `auth/register.php:121-130, 159-174`; `lesson.php:531-532, 794-811`; `result.php:89-92`; `auth/profile.php:110, 149`; `assets/ts/help-center-editor.ts:130-143`; `assets/ts/course-cover-preview.ts:52, 67-82`  
Evidence: การทดสอบโต้ตอบจริงบน Chrome (`runtime-summary.txt:188-225`) พบว่าพิมพ์ `"1234"` (สั้นกว่า `minlength="6"`) ระบบกลับขึ้นป้าย `"อ่อน"` แทนที่จะบอกว่าไม่ครบ 6 ตัวอักษร และพิมพ์ `"abcdef1234"` กระโดดเป็น `"แข็งแรง"` ทันที; ในโค้ด `lesson.php:532` ปุ่ม `"ดูสรุปผลการเรียน"` ลิงก์กลับไป `lesson.php` แทน `result.php`; `lesson.php:794, 811` ปลดล็อกปุ่มก่อน Auto-Submit (เสี่ยงส่งซ้ำ); ฟอร์มข้อสอบ/สอบซ้ำ/โปรไฟล์ไม่ล็อกปุ่มตอนกดส่ง; และ `help-center-editor.ts:130-143` ซ่อนพรีวิวภาพที่ผิดขนาดเงียบ ๆ โดยไม่ขึ้น Error แต่กลับตั้ง `alt.required = true`  
Observed behavior: คำแนะนำรหัสผ่านไม่ตรงเงื่อนไขจริง, ปุ่มจบหลักสูตรพาวนหน้าเดิม, อัปโหลดผิดไม่แจ้งเตือน และกดปุ่มรัว ๆ ส่งซ้ำได้  
Expected behavior: ตัววัดรหัสผ่านแจ้งเตือนเมื่อต่ำกว่า 6 ตัว, ปุ่มสรุปผลเปิด `result.php`, ทุกฟอร์มปิดการใช้งานปุ่มระหว่างส่งข้อมูล และแจ้ง Error ชัดเจนเมื่อไฟล์อัปโหลดไม่ผ่าน  
Steps to reproduce:  
1. เปิด `/auth/register.php` พิมพ์ `"1234"` และ `"abcdef1234"` ในช่องรหัสผ่าน  
2. ตรวจ `lesson.php:531-532` และ `help-center-editor.ts:130-143`  
User impact: ผู้ใช้สับสนตอนสมัครสมาชิก วนกลับหน้าบทเรียนเมื่อเรียนจบ และอาจส่งข้อมูลซ้ำโดยไม่ตั้งใจ  
Root cause: ตรรกะให้คะแนนรหัสผ่านบวกคะแนนตัวเลขก่อนเช็กความยาว, พิมพ์ชื่อไฟล์ปลายทางผิดใน `lesson.php:532` และไม่ได้ใส่ Submit Lock  
Recommended fix: เช็ก `len < 6` ก่อนคำนวณความแข็งแรง, แก้ลิงก์ `lesson.php:532` เป็น `result.php`, ล็อกปุ่ม Submit ระหว่างส่งฟอร์ม และเพิ่มข้อความ Error เมื่อเลือกไฟล์ไม่ถูกต้อง  
Estimated effort: M (3–4 ชั่วโมง)  
Acceptance criteria: พิมพ์ `"1234"` ขึ้นแจ้งต้องอย่างน้อย 6 ตัวอักษร; ปุ่มสรุปผลไป `result.php`; กดส่งซ้ำไม่ยิงคำขอเบิ้ล  
Confidence: สูง (ยืนยันจริงในหน้าสมัครสมาชิก และตรวจโค้ดในส่วนอื่น)

---

### [P2] FE-023 — ขนาดพื้นที่แตะ (Touch Targets) เล็กกว่ามาตรฐาน WCAG 2.2 AA (`24×24 px`) และมาตรฐานมือถือ (`44×44 px`)

Category: Accessibility (WCAG 2.5.8) & Mobile UX  
Location: ลิงก์หัว/ท้ายเว็บ, `auth/login.php`, `auth/register.php`, `help.php`, ปุ่มวิดีโอ `lesson.php`, ปุ่มจัดลำดับ `admin/homepage.php`  
Viewport: มือถือ (`320px–430px`) และเดสก์ท็อป  
File: `assets/css/help-center.css:420, 658-659, 696, 755, 855`; `assets/css/app.css:8371, 8399-8423, 8746, 8764`; `assets/css/homepage-builder.css:264-270, 358`; `includes/layout.php:259`; `auth/login.php:123`; `auth/register.php:145, 153`; `includes/quiz_form.php:64`  
Evidence: วัดขนาดจริงใน Chrome (`runtime-summary.txt:32, 50, 62, 78, 125, 136`):  
- **ต่ำกว่า `24×24 px`:** ลิงก์เดี่ยว `"← กลับหน้าหลัก"` ใน `register.php` (`90×18 px`), `"สมัครสมาชิก"` ใน `login.php` (`75×18 px`), Breadcrumb หน้าคู่มือ (`53×23 px`), ลิงก์ PDF ใน FAQ (`198×20 px`), ลิงก์ท้ายเว็บ (`147×20 px`)  
- **ต่ำกว่า `44×44 px` บนมือถือ:** ปุ่ม `"วิธีใช้งาน"` (`40×40 px`) และ `"เข้าสู่ระบบ"` (`102×40 px`) บนหน้าแรกมือถือ, ปุ่มท้ายเว็บ (`36 px`), เมนูบน `layout.php` ที่ถูก `help-center.css:658` บีบเหลือ `38 px`, ปุ่มวิดีโอ (`36–38 px`) และแถบเลื่อนวิดีโอ (`28 px`), ตัวจับลากใน `homepage-builder.css` (`~26 px`)  
Observed behavior: ปุ่มและลิงก์หลายจุดแตะให้ตรงได้ยากบนหน้าจอสัมผัส  
Expected behavior: ปุ่ม/ลิงก์เดี่ยวทุกจุดมีขนาดอย่างน้อย `24×24 px` (WCAG 2.2 AA) และ `>= 44×44 px` สำหรับปุ่มหลักบนมือถือ  
Steps to reproduce:  
1. วัดความสูงองค์ประกอบบน `/auth/register.php`, `/help.php` และ `/index.php` ที่ `375×812`  
User impact: แตะพลาดง่าย โดยเฉพาะผู้เรียนวัยผู้ใหญ่และผู้สูงอายุซึ่งเป็นกลุ่มเป้าหมายหลักของ สกร.  
Root cause: แท็ก `<a>` เปลือยไม่มี Padding และกำหนดความสูง `36–40px` แทน `44px`  
Recommended fix: เพิ่ม `inline-flex; align-items: center; min-height: 44px` (หรืออย่างน้อย `28–36px` พร้อมระยะห่าง) ให้ลิงก์เดี่ยว และปรับปุ่มหัวเว็บ/วิดีโอมือถือเป็น `>= 44px`  
Estimated effort: S (2–3 ชั่วโมง)  
Acceptance criteria: ไม่มีปุ่ม/ลิงก์เดี่ยวเล็กกว่า `24×24 px` และปุ่มควบคุมหลักบนมือถือ `>= 44×44 px`  
Confidence: สูง (วัดจริงใน Chrome CDP + ซอร์ส CSS)

---

### [P2] FE-024 — ขาด SEO Metadata พื้นฐานในหน้าสาธารณะ (`description`, OG, Canonical, `robots.txt`, `sitemap.xml`) และขาด `noindex` ในหน้าเกียรติบัตรที่มีชื่อจริง

Category: Technical SEO & Privacy  
Location: `<head>` ของ `homepage_view.php`, `layout.php`, `login.php`, `register.php`, `certificate_view.php` และโฟลเดอร์รากโปรเจกต์  
Viewport: ทุกขนาดหน้าจอ  
File: `includes/homepage_view.php:648-665`; `includes/layout.php:108-125`; `certificate_view.php:51`  
Evidence: ตรวจ DOM จริง (`runtime-summary.txt:119, 313-314`): ไม่มี `meta description`, ไม่มี `canonical`, ไม่มี Open Graph / Twitter Card, ไม่มี `robots.txt` และ `sitemap.xml` ในทางกลับกัน `certificate_view.php:51` ใส่ชื่อ-นามสกุลจริงของผู้เรียนไว้ใน `<title>` โดย **ไม่มี `<meta name="robots" content="noindex, nofollow">`**  
Observed behavior: เมื่อนำลิงก์หน้าเรียนหรือศูนย์ช่วยเหลือไปแชร์ใน LINE/Facebook จะไม่มีรูปและคำอธิบายประกอบ และ Search Engine อาจจัดทำดัชนีชื่อจริงของผู้รับเกียรติบัตรได้  
Expected behavior: หน้าสาธารณะ (`index.php`, `help.php`) ควรมี `description`, `canonical`, Open Graph (`og:title`, `og:description`, `og:image`), มี `robots.txt`/`sitemap.xml` และใส่ `noindex` ใน `certificate_view.php`, `shared_quiz.php`, `auth/*`, `admin/*`  
Steps to reproduce:  
1. ตรวจ `<head>` ของ `/index.php`, `/help.php`, `certificate_view.php` และตรวจโฟลเดอร์รากหา `robots.txt`  
User impact: พรีวิวลิงก์บน LINE/โซเชียลไม่น่าสนใจ และเสี่ยงข้อมูลส่วนบุคคลบนเกียรติบัตรถูกค้นเจอใน Google  
Root cause: เทมเพลต `<head>` ใส่เฉพาะ `<title>`, `viewport` และ Favicon  
Recommended fix: เพิ่มพารามิเตอร์ `$meta` ใน `render_header()` และ `render_learning_homepage()`, ใส่ `noindex` ในหน้าเกียรติบัตร/Auth/Admin และเพิ่มไฟล์ `robots.txt` + `sitemap.xml`  
Estimated effort: S (2–3 ชั่วโมง)  
Acceptance criteria: `/index.php` และ `/help.php` มี OG + Description ครบ; `certificate_view.php` มี `noindex`; `/robots.txt` คืนค่า `200 text/plain`  
Confidence: สูง (ยืนยันขณะรันจริงใน Chrome CDP)

---

### [P2] FE-025 — ขาด HTTP Security Headers เกือบทั้งระบบ และส่ง Attempt Token ผ่าน Query String

Category: Frontend Security & Reliability  
Location: Entry Point PHP หลัก (`layout.php`, `homepage_view.php`, `auth/*`, `admin/*`, `api/*`) และ `attempt_url()` (`includes/helpers.php:415-423`)  
Viewport: ทุกขนาดหน้าจอ  
File: `includes/helpers.php:415-423`; `includes/layout.php:93-125`; `lesson.php:736`; `help.php:9-11`  
Evidence: ตรวจ HTTP Header จริง (`runtime-summary.txt:296-314`): ไม่พบ `Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options` และ `Referrer-Policy` ใน `/index.php`, `/auth/*`, `/admin/*`, `/lesson.php`, `/certificate_view.php` และ `/api/student_courses.php` (มีเฉพาะ `help.php` และ `homepage_preview.php`) นอกจากนี้ `attempt_url()` แนบ `token=` ใน URL และ `lesson.php:736` ใช้ `json_encode` โดยไม่ใส่ Flag `JSON_HEX_TAG`  
Observed behavior: ขาดการป้องกัน Clickjacking, MIME-Sniffing และ Referrer ระดับเซิร์ฟเวอร์ และ Token ของรอบเรียนถูกเก็บค้างไว้ใน Browser History และ Server Log  
Expected behavior: ส่ง Security Headers มาตรฐานจากศูนย์กลางใน `helpers.php`, ใส่ `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` ทุกครั้งที่ฝัง JSON ใน `<script>` และวางแผนย้าย Token ของสมาชิกออกจาก GET Query String  
Steps to reproduce:  
1. ดูตาราง Header ใน `frontend-audit/reports/runtime-summary.txt:296-314`  
User impact: เพิ่มความเสี่ยงด้าน Clickjacking และการรั่วไหลของลิงก์รอบเรียน  
Root cause: เพิ่ม Security Headers แยกเป็นรายไฟล์เฉพาะฟีเจอร์ใหม่แทนการตั้งค่ากลาง  
Recommended fix: เพิ่มฟังก์ชันส่ง Header พื้นฐาน (`X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`, `X-Frame-Options: SAMEORIGIN`) ตั้งแต่จุดเริ่มต้นของ `helpers.php` และเพิ่ม JSON Encoding Flags  
Estimated effort: M (3–5 ชั่วโมงสำหรับ Headers + JSON; L สำหรับย้าย Token)  
Acceptance criteria: ทุกหน้า HTML/API ส่ง `nosniff`, `same-origin` และ `X-Frame-Options` ครบถ้วน  
Confidence: สูง (ยืนยันจากการตรวจ HTTP Response จริง)

---

### [P2] FE-026 — ความติดขัดในการใช้งานหลังบ้าน: เปลี่ยนหลักสูตรแล้วงานที่แก้หายทันที, ไม่มี Undo, แก้ผู้ใช้แล้วล้างตัวกรอง และใช้ `document.execCommand()` ที่เลิกสนับสนุนแล้ว

Category: UX, Browser Compatibility & Admin Experience  
Location: `admin/certificate_settings.php`, `admin/users.php`, `admin/homepage.php`, `assets/ts/help-center-editor.ts`  
Viewport: ทุกขนาดหน้าจอ  
File: `admin/certificate_settings.php:414, 1317-1342`; `admin/users.php:53, 335, 524, 559`; `admin/homepage.php:249`; `assets/ts/homepage-builder.ts:18-28`; `assets/ts/help-center-editor.ts:15, 41-53`  
Evidence:  
- `admin/certificate_settings.php:414`: เปลี่ยน `#course_id` แล้ว Redirect ทันทีทำให้งานจัดตำแหน่งที่ยังไม่บันทึกหายหมด และการลบองค์ประกอบ (`L1317-1342`) ไม่มีทั้งการยืนยันและ Undo  
- `admin/users.php:53`: แก้ชื่อ/รีเซ็ตรหัสผ่านแล้ว Redirect กลับ `users.php` เปล่า ๆ ล้างค่าค้นหาและเลขหน้าทั้งหมด  
- `admin/homepage.php:249`: ปุ่มเผยแพร่หน้าแรกทำงานทันทีโดยไม่ถามยืนยัน และไม่มี `beforeunload` เตือนเมื่อยังไม่บันทึก  
- `assets/ts/help-center-editor.ts`: ใช้ `document.execCommand()` ที่ถูกถอดออกจากมาตรฐานเว็บ และ `window.prompt()` ที่ทำงานเงียบไม่แทรกลิงก์หากไม่ได้คลุมดำข้อความไว้ก่อน  
Observed behavior: ผู้ดูแลระบบเสี่ยงทำงานเสียเปล่า เสียจังหวะตอนจัดการรายชื่อ และแทรกลิงก์ใน CMS ไม่ได้หากไม่คลุมข้อความ  
Expected behavior: มีการแจ้งเตือนก่อนทิ้งงานที่ยังไม่บันทึก, คงพารามิเตอร์ค้นหา/หน้าหลังบันทึก, มียืนยันก่อนเผยแพร่หน้าแรก และเปลี่ยน `window.prompt()` เป็นช่องกรอก Inline  
Steps to reproduce:  
1. ตรวจ `admin/certificate_settings.php:414`, `admin/users.php:53` และ `assets/ts/help-center-editor.ts:41-53`  
User impact: เสียเวลาทำงานซ้ำและเสี่ยงเผยแพร่หน้าแรกโดยไม่ตั้งใจ  
Root cause: ใช้ `onchange` Redirect ตรง ๆ และไม่ได้เก็บ State ตัวกรอง/Dirty State  
Recommended fix: เพิ่ม Dirty-state check + `beforeunload`, แนบ Query String เดิมในฟอร์ม `admin/users.php`, เพิ่ม `<details>` ยืนยันก่อนเผยแพร่หน้าแรก และปรับการแทรกลิงก์ใน `help-center-editor.ts`  
Estimated effort: M (5–8 ชั่วโมง)  
Acceptance criteria: เปลี่ยนหลักสูตรขณะมีงานค้างจะเตือนก่อน; แก้ชื่อผู้ใช้แล้วหน้าจอยังอยู่หน้าค้นหาเดิม; แทรกลิงก์ทำงานได้แม้ไม่คลุมข้อความ  
Confidence: สูง (ยืนยันในซอร์สโค้ด)

---

### [P2] FE-027 — `help-center.css` ไม่รองรับ `prefers-reduced-motion` บนหน้าแรก, วาง `<link>`/`<script>` กลาง `<body>` และ `tailwind.config.cjs` ขาดไฟล์เป้าหมาย

Category: Motion, Performance & Build Quality  
Location: `assets/css/help-center.css`, `tailwind.config.cjs`, `includes/certificate_page.php`, `admin/course_form.php`, `admin/homepage.php`, `admin/help_center.php`, `admin/certificate_settings.php`  
Viewport: ทุกขนาดหน้าจอ  
File: `assets/css/help-center.css:162-825`; `tailwind.config.cjs:2-6`; `includes/certificate_page.php:35`; `admin/course_form.php:175`; `admin/homepage.php:73-74`; `admin/help_center.php:145`; `admin/certificate_settings.php:116-118`  
Evidence: `help-center.css` มี Transition 18 จุดแต่ไม่มีบล็อก `prefers-reduced-motion: reduce` ครอบคลุม (บน `index.php` ซึ่งไม่ได้โหลด `app.css` จึงยังเคลื่อนไหวอยู่); `tailwind.config.cjs` ตกหล่น `help.php` และ `assets/ts/*.ts`; `admin/homepage.php:73` โหลด `homepage-utilities.css` ซ้ำกับ `site-utilities.css`; และมี 5 หน้าวางแท็ก `<link rel="stylesheet">` ไว้กลาง `<body>`  
Observed behavior: ผู้ที่ตั้งค่าลดการเคลื่อนไหวยังเจอปุ่มเด้งบนหน้าแรก, เสี่ยงเกิดอาการสไตล์กระพริบ (FOUC) และคลาส Tailwind ที่เพิ่มใน `help.php`/`.ts` จะไม่ถูกคอมไพล์  
Expected behavior: เพิ่ม `@media (prefers-reduced-motion: reduce)` ใน `help-center.css`, ให้ `render_header()` รับพารามิเตอร์ใส่ CSS ใน `<head>` และแก้ Glob ใน `tailwind.config.cjs`  
Steps to reproduce:  
1. ตรวจ `tailwind.config.cjs:2-6`, `help-center.css` และ `includes/certificate_page.php:35`  
User impact: ความไม่สบายตาสำหรับผู้แพ้การเคลื่อนไหว, FOUC และความเสี่ยงตอน Build  
Root cause: `render_header()` ไม่มีช่องแทรก `<head>` เพิ่มเติมและ Glob ของ Tailwind ยังไม่อัปเดต  
Recommended fix: เพิ่มบล็อกลดแอนิเมชันใน `help-center.css`, เพิ่ม `$extraHead` ใน `render_header()`, อัปเดต `tailwind.config.cjs` และลบการโหลด `homepage-utilities.css` ซ้ำใน `admin/homepage.php:73`  
Estimated effort: S (2–3 ชั่วโมง)  
Acceptance criteria: ไม่มีแอนิเมชันทำงานเมื่อเปิด `prefers-reduced-motion: reduce`; ไม่มี `<link rel="stylesheet">` ใน `<body>`; `npm run build` สแกน `help.php` และ `assets/ts/*.ts`  
Confidence: สูง (ยืนยันทั้งขณะรันจริงและในซอร์สโค้ด)

---

## 13. ประเด็นความสำคัญต่ำ (Low-Priority Findings — P3)

### [P3] FE-028 — หน้าแรกสำหรับผู้เยี่ยมชมใหม่มีภาระทางสายตาสูง: ทัวร์แนะนำเด้งบังทันที, 4 กล่องข้อมูลว่าง และข้อความหลักสูตรแบบทดสอบ

Category: Visual Hierarchy, UX & Content  
Location: หน้าแรก (`/index.php`)  
Viewport: ทุกขนาดหน้าจอ  
File: `includes/homepage_view.php:445-619, 719-720`; `assets/ts/help-center.ts:86-92`  
Evidence: ภาพ `index-tour-dialog-1440x900.png` และ `index-1440x900-full.png`  
Observed behavior: เมื่อเข้าหน้าแรกครั้งแรก Modal ทัวร์แนะนำ (`data-help-tour-auto`) เด้งคลุมหน้าจอทันทีก่อนเห็นหลักสูตร; เมื่อปิดออก 4 จาก 7 ส่วนบนหน้าแรกเป็นผู้เรียนที่ยังไม่ล็อกอินซึ่งแสดงค่าว่าง/เลข `0`; และคำอธิบายหลักสูตรที่ 2 มีข้อความลักษณะทดสอบ (`"ทำให้ครบองค์ประกอบ"`) ส่วนหลักสูตรที่ 3 มี `0 ข้อสอบ` และเคาะวรรคเกิน (`"เรียนรู้ด้วย ครับ"`)  
Expected behavior: ผู้เยี่ยมชมใหม่ควรเห็นหลักสูตรทันทีโดยไม่ถูก Modal ขวาง, ปรับย่อส่วนข้อมูลส่วนตัวที่ยังว่างไว้จนกว่าจะเริ่มเรียน และปรับข้อความหลักสูตรให้สมบูรณ์ก่อนใช้งานจริง  
Steps to reproduce:  
1. เปิด `/index.php` ในหน้าต่าง Incognito ใหม่  
User impact: เพิ่มแรงเสียดทานในการเข้าชมครั้งแรก  
Root cause: แสดงทุก Section ของแดชบอร์ดเหมือนกันทั้งผู้เยี่ยมชมและสมาชิก พร้อมเปิด Auto-Tour ทันที  
Recommended fix: ปิดการเด้ง Modal อัตโนมัติ (คงปุ่ม `"ดูขั้นตอนแนะนำ"` ไว้ให้กดเอง), ย่อหรือซ่อนกล่องว่างของ Guest และตรวจทานคำอธิบายหลักสูตรในหลังบ้าน  
Estimated effort: S (2–3 ชั่วโมง)  
Acceptance criteria: ผู้เข้าชมใหม่เห็นคลังหลักสูตรทันทีโดยไม่มี Modal ขวาง และข้อความหลักสูตรพร้อมใช้งานจริง  
Confidence: สูง (ยืนยันด้วยภาพหน้าจอ)

---

### [P3] FE-029 — แสดงเครดิตผู้พัฒนาซ้ำซ้อน 3 ชั้นติดกันในหน้าอ่านคู่มือ และ Hardcode ปี `© 2026`

Category: Visual Polish & Content Consistency  
Location: `help.php` และ `includes/layout.php`  
Viewport: ทุกขนาดหน้าจอ  
File: `help.php:111, 297-300`; `includes/layout.php:257`  
Evidence: ภาพ `help-article-1440x900-full.png` แสดงแถบเครดิตผู้พัฒนาเรียงซ้อนกันถึง 3 แถบภายในระยะ 200px (`.hc-article-credit`, `.hc-credit-card`, `.site-footer`) และ `layout.php:257` ใส่เลข `© 2026` ตายตัว  
Observed behavior: ข้อมูลซ้ำซ้อนท้ายหน้าและเลขปีจะล้าสมัยเมื่อขึ้นปีใหม่  
Expected behavior: แสดงเครดิตบนหน้าจอเพียง 1 จุด (ที่ Footer) โดยซ่อน `.hc-article-credit` ให้แสดงเฉพาะตอนพิมพ์/ส่งออก PDF และใช้ `date('Y')`  
Steps to reproduce:  
1. เปิด `/help.php?article=student-sign-in` แล้วเลื่อนลงล่างสุด  
User impact: ลดความเรียบร้อยทางสายตาเล็กน้อย  
Root cause: แยกใส่เครดิตไว้ทั้งในบทความ, กรอบ Help Center และ Footer หลักโดยไม่ได้ซ่อนส่วนซ้ำบนหน้าจอ  
Recommended fix: แสดง `.hc-article-credit` เฉพาะใน `@media print`/`.hc-pdf-capture`, นำ `.hc-credit-card` ที่ซ้ำกับ Footer ออก และเปลี่ยนปีเป็น `<?= date('Y') ?>`  
Estimated effort: XS (30 นาที)  
Acceptance criteria: เครดิตแสดง 1 ครั้งบนหน้าจอ และ 1 ครั้งในไฟล์ PDF/ฉบับพิมพ์  
Confidence: สูง (ยืนยันด้วยภาพหน้าจอ)

---

### [P3] FE-030 — เมนูหน้าแรกไฮไลต์ค้างที่ปุ่มแรก (`:first-child`), ปกใช้ `object-fit: contain` และ Placeholder เลขบัตรมือถือถูกตัดปลาย

Category: Visual Polish & Micro-UX  
Location: `assets/css/homepage.css`, `auth/login.php`  
Viewport: ทุกขนาดหน้าจอ (Placeholder ถูกตัดที่ `375×812` และ `320×568`)  
File: `assets/css/homepage.css:104, 245`; `auth/login.php:135`  
Evidence: ภาพ `index-1440x900-full.png` และ `login-student-375x812.png` — `homepage.css:104` ไฮไลต์ `.nh-nav a:first-child` ตายตัวไม่เปลี่ยนตามการคลิก; `homepage.css:245` ใช้ `object-fit: contain` (ต่างจาก `object-fit: cover` ใน `CONTEXT.md`) ทำให้ภาพที่ไม่ใช่ `16:9` มีขอบเหลือ และภาพบุคคลไม่มี `object-position: center 25%`; ส่วน `login-student-375x812.png` ตัวอย่าง `G123456789012` ถูกตัดเลข `2` ตัวสุดท้ายออกเหลือ `...G12345678901`  
Observed behavior: ป้ายสถานะเมนูไม่เปลี่ยนตามส่วนที่ดู, ตัวอย่างรหัส G บนมือถือดูเหมือนมีแค่ 11 หลัก และภาพปกที่ไม่ใช่ 16:9 จะมีแถบว่างด้านข้าง  
Expected behavior: ใช้ `object-fit: cover; object-position: center 25%`, ย่อข้อความ Placeholder บนมือถือให้แสดงครบ 13 หลัก และปรับไฮไลต์เมนูให้สื่อตรงความจริง  
Steps to reproduce:  
1. เปิด `/auth/login.php?tab=student` ที่ความกว้าง `375×812`  
User impact: จุดขัดสายตาเล็กน้อยและอาจทำให้นักศึกษาเข้าใจจำนวนหลักของรหัส G คลาดเคลื่อน  
Root cause: กฎ `:first-child` แบบคงที่, `object-fit: contain` และข้อความ Placeholder ยาวเกินความกว้าง Input มือถือ  
Recommended fix: ย่อ Placeholder เป็น `"1234567890123 หรือ G123456789012"`, เปลี่ยน `.nh-cover img` เป็น `object-fit: cover; object-position: center 25%` และอัปเดตเมนูด้วย `IntersectionObserver` หรือลบไฮไลต์ค้าง  
Estimated effort: S (1–2 ชั่วโมง)  
Acceptance criteria: มือถือ `375px` เห็นตัวอย่างรหัสครบ 13 หลัก; ปกเต็มกรอบสวยงาม  
Confidence: สูง (ยืนยันด้วยภาพหน้าจอและซอร์สโค้ด)

---

### [P3] FE-031 — ขาด `width`/`height` ในแท็ก `<img>`, ไฟล์บางตัวยังไม่ติด `?v=`, Polling YouTube 250ms ทำงานค้าง และโลโก้ PNG ใหญ่ 52 KB

Category: Performance Hygiene  
Location: `includes/homepage_view.php`, `includes/layout.php`, `includes/certificate_renderer.php`, `includes/certificate_page.php`, `lesson.php`, `shared_quiz.php`, `assets/images/sena-learning-logo.png`  
Viewport: ทุกขนาดหน้าจอ  
File: `includes/homepage_view.php:339, 655, 659`; `includes/layout.php:119`; `lesson.php:1713-1747, 1808`; `shared_quiz.php:214`; `includes/certificate_renderer.php:108, 125, 194, 257`; `includes/certificate_page.php:101`  
Evidence: `runtime-summary.txt:121, 127` พบว่าภาพปกไม่มี `width`/`height`, โลโก้ `sena-learning-logo.png` หนัก **51.9 KB** (`256×256` แต่แสดงแค่ `36–44px`), ไฟล์ `type.css`, `homepage-utilities.css`, `quiz-form.js` ไม่มี `?v=filemtime(...)` และ `lesson.php:1713-1747` รัน `setInterval(..., 250)` ตลอดเวลาแม้หยุดวิดีโอแล้ว  
Observed behavior: เสี่ยงแคชค้างเวลาอัปเดตไฟล์และสิ้นเปลือง CPU/แบตเตอรี่เล็กน้อยขณะพักวิดีโอ  
Expected behavior: ใส่ `?v=filemtime(...)` ครบทุกไฟล์, บีบอัดโลโก้ `< 10 KB`, ใส่ `width`/`height` และหยุด Interval เมื่อวิดีโอ Pause/Ended  
Steps to reproduce:  
1. ตรวจรายการ Request ใน `runtime-summary.txt:127` และ `lesson.php:1713-1747`  
User impact: ผลกระทบเล็กน้อยต่อแบตเตอรี่มือถือและการรีเฟรชแคชหลังอัปเดต  
Root cause: ตกหล่นในบางไฟล์และไม่ได้เก็บตัวแปร ID ของ `setInterval`  
Recommended fix: เติม `?v=`, บีบอัดโลโก้เป็น `96×96` WebP/PNG, เติม `width`/`height` และเปิด/ปิด YouTube Interval ใน `onStateChange`  
Estimated effort: S (1–2 ชั่วโมง)  
Acceptance criteria: ไฟล์ Static ทุกตัวมี `?v=`, โลโก้ `< 10 KB` และ Interval หยุดเมื่อพักวิดีโอ  
Confidence: สูง (ยืนยันจาก Network Waterfall และซอร์สโค้ด)

---

### [P3] FE-032 — กฎ `@media print` ชนกันทั้งระบบ, `<dialog>` เกียรติบัตรคลิกพื้นหลังปิดไม่ได้, `requestSubmit` ใน Safari เก่า และไฟล์ทดสอบตกค้างใน Webroot

Category: Browser Compatibility & Repository Hygiene  
Location: `assets/css/app.css`, `includes/certificate_page.php`, `assets/ts/certificate-export.ts`, `assets/ts/homepage-builder.ts`, โฟลเดอร์ราก  
Viewport: ทุกขนาดหน้าจอ  
File: `assets/css/app.css:5871-5920`; `includes/certificate_page.php:94`; `assets/ts/certificate-export.ts:291, 383`; `assets/ts/homepage-builder.ts:21`; ไฟล์ untracked ในราก (`test_cert.php`, `test_cert2.php`, `test_gen.php`, `test_mock.php`, `test_output.html`, `output.html`, `output_dump.html`)  
Evidence: `app.css:5871-5920` ตั้ง `@page { size: A4 landscape; margin: 0; }` แบบครอบทั้งระบบจนไปชนกับแนวตั้งใน `help-center.css:876`; `<dialog data-certificate-dialog>` ไม่มีตัวปิดเมื่อคลิกพื้นหลัง; `homepage-builder.ts:21` เรียก `requestSubmit` โดยไม่เช็กฟีเจอร์ (พังใน Safari < 16); และมีไฟล์ `test_*.php` ตกค้างในโฟลเดอร์ htdocs (แม้ติด `.gitignore`)  
Observed behavior: พิมพ์หน้าอื่นที่ไม่ใช่เกียรติบัตรเพี้ยนเป็นแนวนอน, โมดอลเกียรติบัตรคลิกข้างนอกไม่ปิด และมีสคริปต์ทดลองค้างใน Webroot เครื่อง  
Expected behavior: จำกัด `@page landscape` เฉพาะหน้าเกียรติบัตร, เพิ่มตัวคลิกพื้นหลังปิดให้โมดอล, ตรวจ `requestSubmit` ก่อนเรียก และลบไฟล์ทดลองออกจาก Webroot หลังใช้งาน  
Steps to reproduce:  
1. ตรวจ `app.css:5871-5920`, `certificate_page.php:94`, `homepage-builder.ts:21` และรายชื่อไฟล์ในโฟลเดอร์ราก  
User impact: ความไม่สะดวกเวลาสั่งพิมพ์และกรณีเบราว์เซอร์รุ่นเก่า  
Root cause: วางกฎพิมพ์เกียรติบัตรไว้ใน `app.css` ส่วนกลาง  
Recommended fix: แยกกฎพิมพ์เกียรติบัตรด้วย Named `@page` หรือ CSS เฉพาะหน้า, เพิ่ม Backdrop-dismiss ใน `certificate-export.ts`, เช็ก `'requestSubmit' in editor` และเก็บกวาดไฟล์ทดลองออกจาก `htdocs`  
Estimated effort: S (1–2 ชั่วโมง)  
Acceptance criteria: พิมพ์หน้า `help.php`/`admin/attempts.php` เป็นแนวตั้งปกติ และคลิกพื้นหลังปิดโมดอลเกียรติบัตรได้  
Confidence: สูง (ยืนยันในซอร์สโค้ด)

---

## 14. บทวิจารณ์งานออกแบบภาพ (Visual Design Review — มุมมอง Design Director)

### จุดแข็งที่ควรรักษาไว้
- **บุคลิกภาพแบรนด์ที่สงบ น่าเชื่อถือ และเหมาะกับสถานศึกษาไทย (`index-1440x900-full.png`, `login-general-1440x900.png`):** โทนสีเขียว Teal สุขุม (`#0d6c64` / `#092a33`), พื้นหลังขาวอมมิ้นต์ (`#f5f9f7`), ไอคอนเส้นบาง `1.75px` และฟอนต์ `Anuphan` ให้ความรู้สึกทันสมัย สบายตา เป็นทางการอย่างเป็นมิตร และไม่ดูเป็นเทมเพลต AI สำเร็จรูป (ไม่มีแสงนีออนม่วงหรือเอฟเฟกต์ฟุ่มเฟือย)
- **โครงสร้างศูนย์ช่วยเหลืออ่านง่าย (`help-index-1440x900-full.png`):** แยกกลุ่มเป้าหมาย (นักศึกษา ศกร. vs ประชาชนทั่วไป), ขั้นตอน 4 ขั้น, หมวดหมู่ และ FAQ ได้เป็นระเบียบมาก

### จุดบกพร่องทางภาพที่พบชัดเจนจากภาพจับหน้าจอ
1. **หน้าตาแยกเป็นคนละระบบ (ข้อบกพร่องเชิงวัตถุวิสัย):** การข้ามจาก `index.php` (หัวเว็บขาวสะอาด) ไป `help.php` (หัวเว็บไล่สีน้ำเงิน-ฟ้า-เขียวอมเหลือง) หรือจาก `auth/login.php` (การ์ดแบ่งสองฝั่งเรียบหรู) ไป `auth/register.php` (พื้นหลังไล่สีน้ำเงิน-เขียวลายตารางแบบเก่า) ทำให้ประสบการณ์แบรนด์ขาดตอนชัดเจน
2. **หัวเว็บพังช่วงแท็บเล็ตและซูม 200% (`index-768x1024-viewport.png`, `index-zoom200-1440x900.png`):** เป็นจุดบกพร่องที่สะดุดตาและรุนแรงที่สุดในเชิง Visual
3. **Footer ลอยตัดกลางจอ (`certificate-404-1440x900.png`, `install-1440x900.png`):** ทำให้หน้าสั้นและหน้า Error ดูเหมือนงานยังทำไม่เสร็จ
4. **เครดิตซ้ำ 3 ชั้น (`help-article-1440x900-full.png`):** รบกวนความเรียบร้อยท้ายบทความ
5. **ข้อเสนอแนะเชิงสร้างสรรค์ *(ระบุชัดเจนว่าเป็นความเห็นเชิงออกแบบเพิ่มเติม ไม่ใช่ข้อบกพร่อง)*:**
   - *ภาพปกแบบไม่มีรูป:* การ์ดที่ไม่มีรูปอัปโหลดมีพื้นที่สีพาสเทลสูง ~223px พร้อมไอคอนเล็กตรงกลางเพียงอันเดียว การเพิ่มลายกราฟิก/ชื่อหมวดเบา ๆ หรือปรับสัดส่วนให้กระชับขึ้นจะช่วยยกระดับความประณีต
   - *น้ำหนักปุ่ม CTA บนการ์ดหลักสูตร:* เมื่อหลักสูตรทั้งหมดต้องเข้าสู่ระบบ ปุ่มบนการ์ดเป็นแบบเส้นขอบจาง ๆ ขณะที่ปุ่ม `"ค้นหา"` เล็ก ๆ กลับมีสีเขียวทึบเด่นกว่า อาจปรับเพิ่มน้ำหนักปุ่มเริ่มเรียนหรือใส่แบนเนอร์เชิญชวนเข้าสู่ระบบด้านบนคลังหลักสูตรครั้งเดียว

---

## 15. บทวิจารณ์ประสบการณ์ผู้ใช้ (UX Review)

- **สถาปัตยกรรมข้อมูล (IA):** แบ่งโครงสร้างหลักได้ดี แต่หน้าแรกสำหรับผู้เยี่ยมชมใหม่ยังแสดงส่วนข้อมูลส่วนตัวที่ว่างเปล่าถึง 4 กล่อง พร้อมเปิดทัวร์แนะนำบังหน้าจอทันทีที่เข้าเว็บ
- **การนำทางและทางตัน:** หน้า 404 ของเกียรติบัตรและแบบทดสอบแชร์ไม่มีปุ่มกลับ; ปุ่ม `"ดูสรุปผลการเรียน"` ที่ `lesson.php:532` ลิงก์ผิดหน้า; มือถือหน้าคู่มือวางปุ่มดาวน์โหลดก่อนเนื้อหา และหน้าแรกมือถือซ่อนปุ่ม Hero CTA
- **แบบฟอร์มและ Feedback:** หน้าล็อกอินนักศึกษา ศกร. (`auth/login.php?tab=student`) ทำได้ดีเยี่ยม (กรองเลขอัตโนมัติ, มีคำอธิบายชัดเจน, มีระบบรอและลองใหม่ 90 วินาทีพร้อม Jitter สำหรับช่วงคนล็อกอินพร้อมกันจำนวนมาก) แต่หน้าสมัครสมาชิก (`auth/register.php`) ยังตามหลังอยู่ (ไม่มีปุ่มดูรหัสผ่าน, ตัววัดความแข็งแรงเพี้ยน, ไม่มีปุ่มสมัครด้วย Google/LINE)
- **สมมติฐานด้าน Conversion *(แยกจากข้อบกพร่อง ต้องวัดผลจริง)*:**
  - *สมมติฐาน:* การซ่อนกล่องสถิติที่ว่างเปล่าและเลิกเด้ง Modal ทัวร์อัตโนมัติสำหรับผู้เยี่ยมชมใหม่ น่าจะช่วยเพิ่มอัตราการคลิกเข้าดูหลักสูตรและการสมัครสมาชิก
  - *สมมติฐาน:* การเพิ่มปุ่มสมัครด้วย Google/LINE ใน `auth/register.php` น่าจะลดอัตราการออกจากหน้าสมัครสมาชิกของประชาชนทั่วไป

---

## 16. บทวิจารณ์การเข้าถึง (Accessibility Review — เป้าหมาย WCAG 2.2 AA)

> **หมายเหตุสำคัญ:** การตรวจด้วยระบบอัตโนมัติใน Chrome CDP ได้เสริมด้วยการกดคีย์บอร์ด `Tab`/`Escape` จริงและตรวจโค้ดทุกไฟล์ แต่ยังไม่ได้ทดสอบด้วยโปรแกรมอ่านหน้าจอจริง (VoiceOver/NVDA) และยังไม่ได้รันตรวจ DOM หน้าหลังบ้านขณะล็อกอิน จึง **ไม่สามารถรับรองความสอดคล้อง WCAG 2.2 AA เต็มรูปแบบได้**

| เกณฑ์ WCAG 2.2 | ระดับ | สถานะ | หลักฐานสำคัญ |
|---|---|---|---|
| **1.3.1 Info & Relationships** | A | **ไม่ผ่าน** | `register.php` ไม่มี `<main>`/`<header>`/`<footer>`; `certificate_settings.php` มี `<label>` ไร้ `for` 8 จุด & ข้าม `h1→h3`; `course_form.php` ซ้อน `<details>` ใน `<label>`; `<nav>` ใน `layout.php` ไม่มี `aria-label`; `lesson.php` วาง `<h1>` ใน `<aside>` |
| **1.4.3 Contrast (Minimum)** | AA | **ไม่ผ่าน** | ปุ่มเข้าสู่ระบบ `#159750` (`3.77:1`); `register.php` `*`/ความแข็งแรง (`2.15–3.77:1`) & `white/60` (`3.01:1`); Placeholder (`2.54:1`); ข้อความจางหลังบ้าน (`2.56–3.50:1`) |
| **1.4.10 Reflow (320px / ซูม 200%)** | AA | **ไม่ผ่าน** | หน้าแรกเมื่อซูม 200% (`720px`) แถบหัวเว็บแตกเป็นคอลัมน์ตัวอักษรเดี่ยวและตัดชื่อแบรนด์ (`index-zoom200-1440x900.png`) |
| **1.4.11 Non-Text Contrast** | AA | **ไม่ผ่าน** | ขอบช่องกรอก `!important` ใน `app.css:6006` (`1.33:1` พื้นสว่าง / `1.18:1` พื้นมืด) และเส้นโฟกัส (`1.30:1`) |
| **2.1.1 Keyboard / 2.5.7 Dragging** | A / AA | **ไม่ผ่าน** | Drag-and-Drop ใน `admin/lessons.php` และแคนวาส `admin/certificate_settings.php` ไม่มีทางเลือกคีย์บอร์ดหรือการแตะ; ตารางเลื่อนแนวนอนหลังบ้านใช้คีย์บอร์ดเลื่อนไม่ได้ |
| **2.4.1 Bypass Blocks** | A | **ผ่านบางส่วน** | มีใน `index.php` และ `layout.php` แต่ขาดใน `auth/login.php` และ `auth/register.php` |
| **2.4.3 Focus Order / Modal Trap** | A | **ไม่ผ่าน** | ลิ้นชัก `<aside>` ใน `admin/lessons.php` และ `admin/questions.php` ไม่ดักโฟกัส; มือถือหน้าคู่มือสลับลำดับการมองเห็นด้วย `grid-row: 1` |
| **2.4.7 Focus Visible** | AA | **ไม่ผ่าน** | `.skip-link:focus { outline: 0; }` (`app.css:5974`, ยืนยันจากการกด Tab จริง); Select ใน `certificate_settings.php` ลบเส้นโฟกัสทิ้ง |
| **2.5.8 Target Size (Minimum)** | AA | **ไม่ผ่าน** | ลิงก์เดี่ยวสูงต่ำกว่า `24px` (`register.php` `18px`, Breadcrumb `23px`, ลิงก์ PDF FAQ `20px`, Footer `20px`) |
| **3.2.2 On Input** | A | **ไม่ผ่าน** | `#course_id` ใน `certificate_settings.php:414` เปลี่ยนหน้าทันทีเมื่อเปลี่ยนค่า (งานที่ยังไม่บันทึกหาย) |
| **4.1.2 Name, Role, Value** | A | **ไม่ผ่าน** | `aria-disabled` บน `<div>` (`lesson.php:208`); ปุ่มเล่น/เต็มจอมี `aria-label` ขัดกับป้ายที่แสดง; ปุ่มไอคอนใน `admin/lessons.php` ไม่มี `aria-label`; ลิ้นชัก `questions.php` ไม่มี `role="dialog"` |
| **4.1.3 Status Messages** | AA | **ไม่ผ่าน** | สถานะวิดีโอและเวลานับถอยหลัง Google Drive ขาด `aria-live`; แบนเนอร์ `install.php` ขาด `role`; `quiz-form.js` รีเฟรช `role="alert"` ทุกครั้งที่กดคีย์ |

---

## 17. ผลการวัดประสิทธิภาพ (Performance Measurements)

> **ข้อจำกัดของข้อมูล:** ตัวเลขทั้งหมดเป็น **ค่าจากการทดสอบในห้องแล็บ (Local Lab Measurements)** บน Headless Chrome `159.0.8154.113` กับ `http://127.0.0.1:8018` ยังไม่มีข้อมูลจากผู้ใช้จริง (Real-User Field Data / CrUX)

| เส้นทาง / เงื่อนไข | คำขอ | ขนาดรวม | DOM Nodes | FCP | LCP (Element) | CLS | คอขวดหลัก |
|---|---:|---:|---:|---:|---:|---:|---|
| `/index.php` (`1440×900`) | 10 | **1,585.7 KB** | 377 | 76 ms | 92 ms (`img`) | `0.0001` | ภาพปก WebP ใบเดียว **1,366.4 KB** (`1672×941`) |
| `/index.php` (`320×568`) | 11 | **1,601.0 KB** | 377 | 192 ms | 240 ms (`p`) | `0.0000` | ภาพปก 1.37 MB + โลโก้ PNG 51.9 KB |
| `/index.php` (**Slow 3G, `390×844`**) | 10 | **1,585.7 KB** | 377 | — | **3,272 ms** | `0.0000` | **LCP ช้า (`> 2.5s`)** จากภาพปก 1.37 MB |
| `/index.php?q=zzzznotfound` | 9 | 211.0 KB | 292 | — | 36 ms | `0.0000` | เบาและเร็วมากเมื่อไม่มีภาพปกขนาดใหญ่ |
| `/auth/login.php` | 9 | 382.7 KB | 67 | — | 56 ms | `0.0002` | โหลด `app.css` 198 KB + `site-utilities` + `help-center.css` ทั้งที่หน้าล็อกอินมี `sign-in.css` 6.3 KB เอง |
| `/auth/register.php` | 9 | 374.4 KB | 61 | — | 256 ms | `0.0001` | `app.css` 198 KB + Google Fonts ภายนอก |
| `/help.php` (หน้าหลัก) | 10 | 422.2 KB | 355 | — | 128 ms | `0.0105` | CSS รวม 257.7 KB + Google Fonts |
| `/help.php?article=student-sign-in` | 12 | **951.4 KB** | 82 | — | 60 ms | `0.0003` | โหลด `html2canvas` + `jsPDF` ล่วงหน้า **563.2 KB** + CSS 257.7 KB |
| `/certificate_view.php` (404) | 9 | 375.1 KB | 60 | — | 40 ms | `0.0001` | โหลด CSS 257.7 KB บนหน้า Error ที่มีแค่ 60 Node |

---

## 18. บทวิจารณ์ด้านวิศวกรรม (Engineering Review)

- **จุดแข็ง:** `php -l` ผ่าน 100% (0 Error), `npx tsc --noEmit` (`strict: true`) ผ่าน 100%, โมดูล TypeScript 6 ตัวใน `assets/ts/` ซิงก์ตรงกับ `assets/js/`, ใช้ PDO Prepared Statements (`ATTR_EMULATE_PREPARES => false`), หน่วง/จำกัดอัตราการล็อกอินนักศึกษา ศกร. อย่างรอบคอบ และโฮสต์ฟอนต์/Vendor JS ไว้ในเซิร์ฟเวอร์เอง
- **ความเสี่ยงเชิงโครงสร้าง:**
  1. ไฟล์ `app.css` เติบโตแบบเขียนต่อท้าย 3 ยุค (`8,970` บรรทัด, `175 !important`, `121` คลาสที่ตายแล้ว) จนเกิดผลข้างเคียงคาดไม่ถึง (เช่น `L6006` ทำลายขอบฟอร์มทั้งเว็บ)
  2. โค้ด JS ซับซ้อนกว่า 2,600 บรรทัดยังฝัง Inline อยู่ใน PHP (`lesson.php`, `certificate_settings.php`, `admin/lessons.php`) และ `quiz-form.js` อยู่นอกระบบ TypeScript
  3. มาตรฐานความปลอดภัยยังไม่เท่ากันระหว่างโค้ดใหม่ (`help.php`, `shared_quiz.php`, `admin/homepage.php`) กับโค้ดเก่า (`install.php`, `admin/lessons.php`, `lesson.php`, `result.php`, `start.php`)
  4. ยังไม่มีชุดทดสอบอัตโนมัติ (Automated E2E / Visual / a11y Tests) ในโปรเจกต์

---

## 19. ผลการทดสอบกรณีขอบเขต (Edge Case Results)

| กรณีทดสอบ | วิธีทดสอบ | ผลลัพธ์ |
|---|---|---|
| **ข้อความไทย+อังกฤษยาวมากไม่มีเว้นวรรค** (ฉีดลงการ์ดบนจอ `375×812`) | Chrome CDP จริง (ในหน่วยความจำ) | **ผ่าน:** `overflowX = 0` หักบรรทัดพอดีกรอบด้วย `overflow-wrap: anywhere` และ `min-width: 0` |
| **ค้นหาไม่พบหลักสูตร** (`/index.php?q=zzzznotfound`) | Chrome CDP จริง | **ผ่าน:** แสดง Empty State ชัดเจน (`0 จาก 3 หลักสูตร`) พร้อมปุ่ม `"ล้างตัวกรอง"` |
| **ซูมเบราว์เซอร์ 200%** (`720×450 @ 2x`) | Chrome CDP จริง | **ไม่ผ่าน (FE-004):** หัวเว็บตัดชื่อแบรนด์และเมนูแตกเป็นคอลัมน์ทีละตัวอักษร |
| **เน็ตช้า Slow 3G** (`400 kbps`, `400 ms`) | Chrome CDP จริง | **ไม่ผ่าน (FE-012):** LCP สูงถึง `3,272 ms` จากภาพปก 1.37 MB |
| **รหัสผ่านสั้นกว่า 6 ตัวในตัววัดความแข็งแรง** (`"1234"`) | Chrome CDP จริง (`register.php`) | **ไม่ผ่าน (FE-022):** ขึ้น `"อ่อน"` แทนการเตือนขั้นต่ำ 6 ตัวอักษร และ `"abcdef1234"` ได้ `"แข็งแรง"` |
| **วางเลขบัตรประชาชนแบบมีขีด/อักษรปน** (`1-2345-...`, `g12-34abc...`) | Chrome CDP จริง (`login.php?tab=student`) | **ผ่าน:** กรองเหลือ `1234567890123` และ `G123456789012` ได้แม่นยำ |
| **ทัวร์แนะนำการใช้งาน & การกด `Escape`** | Chrome CDP จริง (`index.php`) | **ผ่าน (การทำงาน):** ก้าวครบ `1/4 → 4/4`, กด `Escape` ปิดและบันทึก `sena-learning-tour-v1` ลง `localStorage` *(แต่การเปิดอัตโนมัติครั้งแรกบังหน้าแรก — FE-028)* |
| **ปุ่มเปิด/ปิด FAQ ทั้งหมด** | Chrome CDP จริง (`help.php`) | **ผ่าน:** เปิด/ปิด `<details>` ทั้ง 8 ข้อพร้อมอัปเดต `aria-expanded` ถูกต้อง |
| **ลิงก์/รหัสผิดพลาด (404)** | Chrome CDP จริง | **ผ่านบางส่วน:** คืน HTTP `404` ถูกต้อง แต่ `certificate_view.php` และ `shared_quiz.php` ไม่มีปุ่มกลับและ Footer ลอยกลางจอ (FE-017) |
| **เน็ตหลุดตอนวิดีโอจบ / `issued_at` ว่าง / `offsetWidth === 0`** | วิเคราะห์ซอร์สโค้ด | **ไม่ผ่าน (FE-009, FE-011):** ค้าง/ไม่มีปุ่มลองใหม่, เสี่ยง `TypeError` และเสี่ยงวนลูปไม่รู้จบ |

---

## 20. หลักฐานภาพหน้าจอ (Screenshot Evidence)

บันทึกภาพหน้าจอ PNG ทั้งหมด 35 ไฟล์ไว้ใน `frontend-audit/screenshots/`:
- **หน้าแรกและโหมดพิเศษ:** `index-1440x900-full.png`, `index-1440x900-viewport.png`, `index-1280x800-viewport.png`, `index-1920x1080-viewport.png`, `index-2560x1440-viewport.png`, `index-1024x768-viewport.png`, `index-768x1024-viewport.png` (**FE-004**), `index-768x1024-full.png`, `index-844x390-landscape.png` (**FE-004**), `index-zoom200-1440x900.png` (**FE-004**), `index-375x812-full.png` (**FE-019**), `index-375x812-viewport.png`, `index-390x844-viewport.png`, `index-430x932-viewport.png`, `index-320x568-viewport.png` (**FE-019**), `index-320x568-full.png`, `index-tour-dialog-1440x900.png` (**FE-028**), `index-empty-filter-1440x900.png`, `index-darkmode-1440x900.png`
- **เข้าสู่ระบบและสมัครสมาชิก:** `login-general-1440x900.png`, `login-general-375x812.png`, `login-student-1440x900.png`, `login-student-375x812.png` (**FE-030**), `register-1440x900.png` (**FE-016**), `register-375x812.png`
- **ศูนย์ช่วยเหลือ:** `help-index-1440x900-full.png`, `help-index-1440x900-viewport.png`, `help-index-375x812-full.png`, `help-index-375x812-viewport.png`, `help-article-1440x900-full.png` (**FE-029**), `help-article-375x812-viewport.png` (**FE-019**), `help-404-1440x900.png`
- **หน้า 404 และติดตั้งระบบ:** `certificate-404-1440x900.png` (**FE-017**), `shared-quiz-404-1440x900.png` (**FE-017**), `install-1440x900.png` (**FE-001**)

---

## 21. ข้อเสนอแนะการปรับปรุงหลัก (Recommended Improvements)

1. **ปิดช่องโหว่ความปลอดภัยเป็นอันดับแรก:** ล็อก `install.php`, เพิ่ม CSRF ให้ครบทุก POST (`admin/lessons.php`, `start.php`, `lesson.php`, `result.php`, `mark_lesson.php`), กรอง HTML/Embed/URL ใน `lesson.php`, ตรวจ Allowlist ใน `certificate_renderer.php`, ตรวจ MIME/ขนาดไฟล์ Excel และตั้ง HTTP Security Headers จากศูนย์กลาง
2. **แก้จุดพังด้าน Responsive และคอนทราสต์ที่เห็นชัด:** แก้หัวเว็บหน้าแรกช่วง `701–960px` (`FE-004`), ลบกติกา `!important` เส้นขอบช่องกรอกใน `app.css:6006` (`FE-005`), คืนเส้นโฟกัส `.skip-link` (`FE-008`), แก้สีปุ่ม `#159750` (`FE-007`) และยึด Footer ชิดขอบล่าง (`FE-017`)
3. **แก้บั๊กการทำงานและเสถียรภาพ:** แก้คะแนน `100%` ใน `result.php`, แก้ `{{date}}` และ `strtotime()` ใน `certificate_renderer.php`, เพิ่ม Timeout + ปุ่มลองใหม่เมื่อบันทึกวิดีโอล้มเหลวใน `lesson.php` และดักลูป `pageHeight <= 0` ใน `help-center.ts`
4. **ลดขนาดไฟล์โหลดลงอย่างมีนัยสำคัญ:** บีบอัด/ย่อภาพปกตอนอัปโหลด, โหลดไลบรารี PDF แบบ Lazy ในหน้าคู่มือ, ตัด Google Fonts ที่ไม่จำเป็น, ลบ CSS เก่าใน `app.css` และไม่ต้องโหลด `app.css` บนหน้าที่มีสไตล์แยกอย่าง `auth/login.php`
5. **รวมศูนย์ Design System และยกระดับ Accessibility:** สร้าง `tokens.css` กลาง, ย้าย `auth/register.php` มาใช้ `sign-in.css`, ปรับหัว/ท้ายเว็บ `layout.php` ให้เข้าชุดกับหน้าแรก และเพิ่มการควบคุมด้วยคีย์บอร์ด/จอสัมผัสในหลังบ้าน

---

## 22. งานแก้เร็วที่ได้ผลสูง (Quick Wins — ไม่เกิน 2 ชม./รายการ)

1. **ล็อก `install.php` เมื่อ `database_ready()` เป็นจริง** (`FE-001`, ~1 ชม.) — ปิดความเสี่ยงระดับ P0 ทันที
2. **แก้หัวเว็บหน้าแรกพังช่วง `701–960px` และซูม 200%** (`FE-004`, ~1 ชม.) — ใส่ `white-space: nowrap` ที่ `.nh-nav a` และขยับ Breakpoint จาก `700px` เป็น `960px`
3. **ลบบล็อก `border-color: ... !important` (`app.css:6006`) และคืนเส้นโฟกัส `.skip-link`** (`FE-005`, `FE-008`, ~1 ชม.)
4. **ยึด Footer ชิดล่าง (`flex flex-col` + `flex-1`), ปรับสีปุ่ม `#159750` และเพิ่มปุ่มกลับในหน้า 404** (`FE-007`, `FE-017`, ~1 ชม.)
5. **แก้บั๊ก `result.php` (`100%`), `lesson.php:532`, `certificate_renderer.php` (`{{date}}`/`strtotime`) และ `help-center.ts` (`pageHeight <= 0`)** (`FE-009`, `FE-010`, `FE-011`, `FE-022`, ~2 ชม.)
6. **ทำ Lazy-Load ไลบรารี PDF ใน `help.php` และลบ `grid-row: 1` ของ `.hc-reader-side` บนมือถือ** (`FE-012`, `FE-019`, ~1.5 ชม.) — ลดโหลดหน้าคู่มือลงทันที **563 KB**
7. **เพิ่มตรวจ MIME/ขนาดไฟล์ Excel (`FE-015`, ~1 ชม.) และลดแถบเครดิตซ้ำ 3 ชั้นใน `help.php` + เปลี่ยนปี `© 2026`** (`FE-029`, ~30 นาที)

---

## 23. แผนการแก้ไขตามลำดับความสำคัญ (Prioritized Remediation Roadmap)

### ระยะที่ 1 — แก้ไขเร่งด่วนก่อนปล่อยใช้งานจริง (Immediate Fixes: วันที่ 1–3)
- **FE-001:** ปิดกั้น `install.php` หลังติดตั้ง + เพิ่ม CSRF + ซ่อน `DB_NAME`/SQL Error
- **FE-002:** เพิ่ม CSRF Token และ `require_valid_csrf_token()` ให้ครบทุก POST ใน `admin/lessons.php`, `start.php`, `lesson.php`, `result.php`, `mark_lesson.php`
- **FE-003:** กรอง HTML/Embed, บังคับ `http(s)://` กับ `link`, เพิ่ม `rel="noopener noreferrer"` และ `Referrer-Policy`
- **FE-004:** แก้หัวเว็บหน้าแรกช่วง `701–960px` และซูม 200%
- **FE-005 / FE-007 / FE-008:** ลบขอบ Input `!important`, แก้คอนทราสต์ที่ไม่ผ่าน WCAG AA และคืนเส้นโฟกัส `.skip-link`
- **FE-009 / FE-010 / FE-015:** เพิ่ม Allowlist + แก้ `{{date}}` + `strtotime()` ในเกียรติบัตร; แก้ `100%` ใน `result.php`; เพิ่มตรวจ MIME/ขนาดไฟล์ Excel
- **FE-011:** เพิ่ม Fetch Timeout + ปุ่มลองใหม่เมื่อบันทึกวิดีโอล้มเหลวใน `lesson.php` และดักลูป `pageCuts()` ใน `help-center.ts`

### ระยะที่ 2 — ปรับปรุงระยะสั้น (Short-Term Improvements: สัปดาห์ที่ 1–2)
- **FE-012 / FE-031:** ย่อขนาด/บีบอัดภาพปกตอนอัปโหลด, แก้ `fetchpriority` ภาพ LCP, ทำ Lazy-Load PDF ในหน้าคู่มือ, ตัด Google Fonts ที่ซ้ำซ้อน, บีบอัดโลโก้, เติม `?v=` และ `width`/`height`, หยุด Polling YouTube ตอนพักวิดีโอ
- **FE-013 / FE-008 / FE-023:** เพิ่ม `<main>`/Skip Link (`register.php`, `login.php`), ผูก `<label for>` ใน `certificate_settings.php`, ย้าย Tooltip ออกจาก `<label>`, แก้ `aria-live`/ชื่อปุ่มวิดีโอ, ย้ายลิ้นชักหลังบ้านเป็น `<dialog>` และขยายขนาดปุ่มแตะเป็น `>= 24px`/`44px`
- **FE-014 / FE-017 / FE-019 / FE-020:** แก้เมนูมือถือหลังบ้าน 5 ปุ่ม, ลดความกว้างตารางเดสก์ท็อป, ยึด Footer ชิดล่าง + เพิ่มปุ่มหน้า 404, แก้หน้าคู่มือ/Hero/320px บนมือถือ และเปลี่ยน `overflow-x: hidden` เป็น `clip`
- **FE-022 / FE-024 / FE-025 / FE-027:** แก้ตัววัดรหัสผ่าน, ลิงก์ `lesson.php:532`, ป้องกันการกดส่งซ้ำ, ตั้ง HTTP Security Headers กลาง, เพิ่ม SEO/OG/`robots.txt`/`noindex` หน้าเกียรติบัตร, เพิ่ม `prefers-reduced-motion` ใน `help-center.css`, เพิ่ม `$extraHead` ใน `render_header()` และแก้ `tailwind.config.cjs`

### ระยะที่ 3 — ปรับปรุงระยะยาว (Long-Term Improvements: สัปดาห์ที่ 3–6)
- **FE-006 / FE-014 (Canvas):** ทำปุ่มจัดลำดับคีย์บอร์ด/สัมผัสใน `admin/lessons.php` และเพิ่มการย่อขยายจอ + ขยับด้วยคีย์บอร์ด + Undo ใน `admin/certificate_settings.php`
- **FE-016 / FE-018 / FE-021:** รวม Token ไว้ที่ `tokens.css`, ย้าย `auth/register.php` มาใช้ `sign-in.css`, ปรับ `layout.php` ให้เข้าชุดกับ `homepage.css`, ลบ CSS ตาย ~2,500 บรรทัดใน `app.css` + Minify, จัดมาตรฐาน Typography ภาษาไทย (`weight <= 700`, `line-height >= 1.35`, `letter-spacing: 0`) และแยก Inline JS ขนาดใหญ่เข้า `assets/ts/`
- **FE-026 / FE-025 (Tokens):** เลิกใช้ `document.execCommand()`/`window.prompt()`, เพิ่มเตือนก่อนทิ้งงานค้างและคงตัวกรองใน `admin/users.php`, ย้าย Token รอบเรียนของสมาชิกออกจาก Query String และวาง Playwright CI ตรวจ Responsive/a11y อัตโนมัติ

### ระยะที่ 4 — การยกระดับเชิงสร้างสรรค์ทางเลือก *(Optional Creative Enhancements — แยกจากข้อบกพร่อง)*
- **ปรับประสบการณ์แรกพบของผู้เยี่ยมชม (`FE-028`):** เปลี่ยน Modal ทัวร์เด้งบังหน้าแรกเป็นแถบแนะนำแบบไม่ขวางทาง และย่อกล่องสถิติที่ยังเป็นศูนย์สำหรับผู้เยี่ยมชมที่ยังไม่ล็อกอิน
- **ยกระดับภาพปกหลักสูตร (`FE-030`):** เพิ่มกราฟิก/ลายน้ำหมวดหมู่เบา ๆ ให้ภาพปกที่ไม่มีรูปถ่าย และจัดตำแหน่งภาพบุคคล (`object-fit: cover; object-position: center 25%`)
- **ความเท่าเทียมของหน้า Auth:** เพิ่มปุ่มสมัครสมาชิกด้วย Google/LINE ในหน้า `auth/register.php` หลังรวมสไตล์เข้ากับ `sign-in.css`

---

## 24. พื้นที่ที่ยังไม่ได้ทดสอบและข้อจำกัด (Untested Areas and Limitations)

1. **หน้าจอขณะรันจริงหลังเข้าสู่ระบบของผู้เรียน (`start.php` ฟอร์มสาธารณะ, `lesson.php`, `result.php`, `certificate.php`, `certificate_view.php` ใบจริง, `shared_quiz.php` ชุดจริง, `auth/profile.php`):** หลักสูตรที่เผยแพร่อยู่ทั้งหมดในฐานข้อมูลเป็นแบบ `login_required`, ไม่มีลิงก์แชร์แบบทดสอบที่เปิดอยู่, ไม่มีบัญชีทดสอบ และไม่มีการลัดข้ามสิทธิ์หรือแก้ไขฐานข้อมูล จึงตรวจสอบจาก **ซอร์สโค้ด 100%** เท่านั้น
2. **หน้าจอขณะรันจริงของหลังบ้าน (`admin/*.php` 13 หน้า และเทมเพลตหน้าแรกอีก 14 แบบ):** ตรวจสอบจาก **ซอร์สโค้ด 100%** และการตรวจ Redirect `302` เท่านั้น
3. **เบราว์เซอร์เอนจินอื่น (Firefox, Safari/WebKit, iOS Safari, Android Chrome, LINE/Facebook In-App Browser):** การรันจริงทำบน **Google Chrome 159 (Chromium)** แบบจำลองอุปกรณ์เท่านั้น ข้อสังเกตด้าน Safari/Firefox มาจากการวิเคราะห์ซอร์สโค้ด
4. **การทดสอบด้วยโปรแกรมอ่านหน้าจอจริง:** ยังไม่ได้ทดสอบด้วย VoiceOver (macOS/iOS) หรือ NVDA/JAWS
5. **การเชื่อมต่อภายนอกจริง:** ไม่ได้ยิงคำขอจริงไปยัง Google/LINE OAuth, SDL School API, การเล่น YouTube/Google Drive จริง หรือการดาวน์โหลดไฟล์ PDF/PNG จริง
6. **Lighthouse CLI และข้อมูลผู้ใช้จริง (CrUX):** เครื่องไม่ได้ติดตั้ง `lighthouse` CLI และเป็นสภาพแวดล้อม MAMP ภายในเครื่อง

---

## 25. คำตัดสินความพร้อมขึ้น Production (Production Readiness Verdict)

### คำตัดสิน: **ไม่ผ่านเกณฑ์ปล่อยใช้งานจริง (NO-GO — ชะลอการปล่อยจนกว่าจะแก้ P0 และ P1 สำคัญ)**

**เหตุผลประกอบ:**  
แม้ SENA Learning จะมีฐาน PHP/PDO ที่ดี โมดูล TypeScript รุ่นใหม่ที่เรียบร้อย และแนวทางภาพลักษณ์ภาษาไทยที่น่าใช้บนหน้าแรกและหน้าล็อกอิน แต่การปล่อยใช้งานทันทีมีความเสี่ยงสูงทั้งด้านความปลอดภัย การเข้าถึง และหน้าจอพังบนแท็บเล็ต/การซูม:
- **รายการบังคับต้องแก้ก่อนปล่อย (Release Blockers):** `FE-001` (`install.php` เปิดสาธารณะ), `FE-002` (ขาด CSRF ใน `admin/lessons.php` และเส้นทางผู้เรียน), `FE-003` (HTML ดิบ/`javascript:` XSS/Token รั่วใน `lesson.php`), `FE-004` (หัวเว็บแตกช่วง `701–960px` และซูม 200%), `FE-005` (ขอบ Input จาง `1.33:1` ด้วย `!important`), `FE-007` (คอนทราสต์ปุ่ม/ข้อความไม่ผ่าน AA), `FE-008` (`.skip-link` ไม่มีเส้นโฟกัสและลิ้นชักไม่ดักโฟกัส), `FE-009` (CSS Injection/`TypeError`/วันที่ `{{date}}` ผิดในเกียรติบัตร), `FE-010` (`result.php` แสดง `100%` ก่อนสอบ), `FE-011` (วิดีโอขาด Timeout/ลองใหม่ & ลูป PDF ค้าง) และ `FE-015` (อัปโหลด Excel ไม่ตรวจ MIME/ขนาด)
- **เกณฑ์ตรวจซ้ำก่อนขึ้นจริง:** หลังแก้รายการระยะที่ 1 (~2–3 วันทำงาน) แนะนำให้ทดสอบรันจริงพร้อมจับภาพหน้าจอในส่วนผู้เรียนและหลังบ้าน (ด้วยบัญชีทดสอบ) บนทั้ง Chromium และ Safari/WebKit อีกครั้งก่อน Deploy
