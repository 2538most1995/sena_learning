<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

const AC11002_CH2_MIGRATION_KEY = 'course-seed-ac11002-ch2-v1';
const AC11002_CH2_COURSE_TITLE = 'ทักษะการประกอบอาชีพ (อช11002) : บทที่ 2 การทำแผนธุรกิจเพื่อการเข้าสู่อาชีพ';
const AC11002_CH2_COVER_PATH = 'assets/images/courses/ac11002-ch2-cover.webp';

function ensure_ac11002_ch2_course_seeded(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    ensure_learning_access_columns();
    ensure_course_quiz_shuffle_columns();
    ensure_curriculum_tables();
    ensure_lesson_video_settings_columns();

    ensure_database_migration(AC11002_CH2_MIGRATION_KEY, static function (PDO $pdo): void {
        seed_ac11002_ch2_course($pdo);
    });

    $checked = true;
}

function ac11002_ch2_shared_styles(): string
{
    return <<<'CSS'
<style>
.ac2-wrap {
    font-family: inherit;
    color: #0f172a;
    line-height: 1.75;
    display: grid;
    gap: 1.25rem;
}
.ac2-wrap *, .ac2-wrap *::before, .ac2-wrap *::after {
    box-sizing: border-box;
}
.ac2-hero {
    background: linear-gradient(135deg, #06344b 0%, #0f766e 62%, #0d9488 100%);
    color: #ffffff;
    border-radius: 16px;
    padding: 1.5rem 1.75rem;
    box-shadow: 0 12px 28px rgba(6, 52, 75, 0.16);
}
.ac2-badges {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-bottom: 0.75rem;
}
.ac2-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.2rem 0.7rem;
    border-radius: 999px;
    font-size: 0.8rem;
    font-weight: 700;
    background: rgba(255, 255, 255, 0.18);
    color: #f0fdfa;
    border: 1px solid rgba(255, 255, 255, 0.26);
}
.ac2-badge.is-gold {
    background: rgba(245, 158, 11, 0.24);
    border-color: rgba(253, 230, 138, 0.55);
    color: #fef3c7;
}
.ac2-hero h3 {
    margin: 0 0 0.45rem;
    font-size: 1.4rem;
    font-weight: 800;
    line-height: 1.35;
    color: #ffffff;
}
.ac2-hero p {
    margin: 0;
    color: #e6fffa;
    font-size: 0.98rem;
}
.ac2-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 1.25rem 1.4rem;
}
.ac2-card h4 {
    margin: 0 0 0.75rem;
    font-size: 1.12rem;
    font-weight: 800;
    color: #06344b;
}
.ac2-card p {
    margin: 0 0 0.65rem;
}
.ac2-card p:last-child {
    margin-bottom: 0;
}
.ac2-list {
    margin: 0;
    padding-left: 1.25rem;
    display: grid;
    gap: 0.45rem;
}
.ac2-grid-2 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 0.9rem;
}
.ac2-grid-4 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 0.85rem;
}
.ac2-mini {
    border-radius: 12px;
    padding: 1rem 1.1rem;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
}
.ac2-mini strong {
    display: block;
    font-size: 1rem;
    color: #0f172a;
    margin-bottom: 0.35rem;
}
.ac2-mini p {
    margin: 0;
    font-size: 0.92rem;
    color: #334155;
}
.ac2-swot-s { background: #ecfdf5; border-color: #a7f3d0; }
.ac2-swot-s strong { color: #065f46; }
.ac2-swot-w { background: #fffbeb; border-color: #fde68a; }
.ac2-swot-w strong { color: #92400e; }
.ac2-swot-o { background: #eff6ff; border-color: #bfdbfe; }
.ac2-swot-o strong { color: #1e40af; }
.ac2-swot-t { background: #fef2f2; border-color: #fecaca; }
.ac2-swot-t strong { color: #991b1b; }
.ac2-callout {
    border-radius: 12px;
    padding: 1rem 1.2rem;
    border-left: 4px solid #0f766e;
    background: #f0fdfa;
    color: #134e4a;
}
.ac2-callout.is-warn {
    border-left-color: #d97706;
    background: #fffbeb;
    color: #78350f;
}
.ac2-callout strong {
    display: block;
    margin-bottom: 0.25rem;
}
.ac2-table-wrap {
    overflow-x: auto;
}
.ac2-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.93rem;
}
.ac2-table th, .ac2-table td {
    padding: 0.65rem 0.8rem;
    border-bottom: 1px solid #e2e8f0;
    text-align: left;
    vertical-align: top;
}
.ac2-table th {
    background: #f1f5f9;
    color: #0f172a;
    font-weight: 700;
}
.ac2-steps {
    display: grid;
    gap: 0.75rem;
}
.ac2-step {
    display: flex;
    gap: 0.85rem;
    align-items: flex-start;
    padding: 0.85rem 1rem;
    border-radius: 12px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
}
.ac2-step-num {
    flex: 0 0 2rem;
    height: 2rem;
    border-radius: 999px;
    background: #0f766e;
    color: #ffffff;
    font-weight: 800;
    font-size: 0.9rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.ac2-chip-row {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin: 0.5rem 0 0.75rem;
}
.ac2-chip {
    appearance: none;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #0f172a;
    border-radius: 999px;
    padding: 0.35rem 0.85rem;
    font-size: 0.88rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 150ms ease, border-color 150ms ease, color 150ms ease;
}
.ac2-chip:hover, .ac2-chip.is-active {
    background: #0f766e;
    border-color: #0f766e;
    color: #ffffff;
}
.ac2-btn {
    appearance: none;
    border: 1px solid #0f766e;
    background: #0f766e;
    color: #ffffff;
    border-radius: 10px;
    padding: 0.55rem 1rem;
    font-size: 0.92rem;
    font-weight: 700;
    cursor: pointer;
}
.ac2-btn:hover {
    background: #0d625b;
}
.ac2-btn.is-outline {
    background: #ffffff;
    color: #0f766e;
}
.ac2-btn.is-outline:hover {
    background: #f0fdfa;
}
.ac2-input, .ac2-textarea {
    width: 100%;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    padding: 0.65rem 0.8rem;
    font-family: inherit;
    font-size: 0.95rem;
    color: #0f172a;
    background: #ffffff;
}
.ac2-input:focus, .ac2-textarea:focus {
    outline: 2px solid rgba(15, 118, 110, 0.25);
    border-color: #0f766e;
}
.ac2-field {
    display: grid;
    gap: 0.35rem;
    margin-bottom: 0.85rem;
}
.ac2-field label {
    font-weight: 700;
    font-size: 0.92rem;
    color: #1e293b;
}
.ac2-feedback {
    margin-top: 0.5rem;
    padding: 0.55rem 0.8rem;
    border-radius: 10px;
    font-size: 0.9rem;
    font-weight: 600;
}
.ac2-feedback.is-ok {
    background: #ecfdf5;
    color: #065f46;
    border: 1px solid #a7f3d0;
}
.ac2-feedback.is-err {
    background: #fef2f2;
    color: #991b1b;
    border: 1px solid #fecaca;
}
.ac2-plan-preview {
    border: 2px solid #0f766e;
    border-radius: 14px;
    padding: 1.25rem;
    background: #f8fffd;
}
.ac2-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.6rem;
    margin-top: 0.9rem;
}
.ac2-meter {
    height: 10px;
    border-radius: 999px;
    background: #e2e8f0;
    overflow: hidden;
    margin: 0.4rem 0 0.75rem;
}
.ac2-meter-fill {
    height: 100%;
    background: linear-gradient(90deg, #0f766e, #14b8a6);
    width: 0%;
    transition: width 220ms ease;
}
@media (max-width: 640px) {
    .ac2-hero { padding: 1.15rem 1.2rem; }
    .ac2-hero h3 { font-size: 1.18rem; }
    .ac2-card { padding: 1rem 1.05rem; }
}
</style>
CSS;
}

function ac11002_ch2_curriculum_blueprint(): array
{
    $style = ac11002_ch2_shared_styles();

    $htmlOverview = $style . <<<'HTML'
<div class="ac2-wrap">
  <div class="ac2-hero">
    <div class="ac2-badges">
      <span class="ac2-badge">รายวิชา อช11002 · ระดับประถมศึกษา</span>
      <span class="ac2-badge is-gold">เรียนออนไลน์ 100%</span>
      <span class="ac2-badge">เวลาเรียนประมาณ 2 ชั่วโมง</span>
    </div>
    <h3>บทที่ 2 การทำแผนธุรกิจเพื่อการเข้าสู่อาชีพ</h3>
    <p>เรียนรู้ครบทุกขั้นตอนตั้งแต่การสำรวจชุมชนด้วยเทคนิค SWOT การกำหนดวิสัยทัศน์ พันธกิจ เป้าหมาย กลยุทธ์ ไปจนถึงการวางแผนปฏิบัติการและการออกแบบแผนธุรกิจฉบับย่อ 1 หน้าด้วยตนเองผ่านระบบออนไลน์</p>
  </div>

  <div class="ac2-card">
    <h4>จุดประสงค์การเรียนรู้</h4>
    <ol class="ac2-list">
      <li>อธิบายความสำคัญและวิเคราะห์ข้อมูลชุมชนด้วยเทคนิค <strong>SWOT</strong> (จุดแข็ง จุดอ่อน โอกาส อุปสรรค) ได้</li>
      <li>กำหนด <strong>วิสัยทัศน์ พันธกิจ เป้าหมาย และกลยุทธ์</strong> ในการทำแผนธุรกิจชุมชนได้</li>
      <li>วาง <strong>แผนปฏิบัติการเบื้องต้น</strong> และตรวจสอบความเป็นไปได้ในการเข้าสู่อาชีพได้ครบ 4 ด้าน</li>
    </ol>
  </div>

  <div class="ac2-card">
    <h4>แผนการเรียนออนไลน์ตลอดหลักสูตร (รวมประมาณ 120 นาที)</h4>
    <div class="ac2-table-wrap">
      <table class="ac2-table">
        <thead>
          <tr>
            <th>ช่วงที่</th>
            <th>หัวข้อและกิจกรรมออนไลน์</th>
            <th>เวลาโดยประมาณ</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td><strong>ช่วงที่ 1</strong></td>
            <td>ปฐมนิเทศ + คลิปเปิดประเด็น + แบบทดสอบก่อนเรียน (Pre-test) 5 ข้อ</td>
            <td>15 นาที</td>
          </tr>
          <tr>
            <td><strong>ช่วงที่ 2</strong></td>
            <td>เรื่องที่ 1: การวิเคราะห์ชุมชน (SWOT Analysis) + วิดีโอการสอน + กิจกรรมฝึกแยก SWOT ออนไลน์</td>
            <td>30 นาที</td>
          </tr>
          <tr>
            <td><strong>ช่วงที่ 3</strong></td>
            <td>เรื่องที่ 2: การกำหนดวิสัยทัศน์ พันธกิจ เป้าหมาย และกลยุทธ์ + วิดีโอการสอน</td>
            <td>30 นาที</td>
          </tr>
          <tr>
            <td><strong>ช่วงที่ 4</strong></td>
            <td>เรื่องที่ 3: การวางแผนปฏิบัติการ (Action Plan) และตรวจความเป็นไปได้ 4 ด้าน + วิดีโอสรุป</td>
            <td>15 นาที</td>
          </tr>
          <tr>
            <td><strong>ช่วงที่ 5</strong></td>
            <td>Workshop ออนไลน์: ใบงานออกแบบแผนธุรกิจฉบับย่อ 1 หน้า เพื่ออาชีพในชุมชนของฉัน</td>
            <td>20 นาที</td>
          </tr>
          <tr>
            <td><strong>ช่วงที่ 6</strong></td>
            <td>สรุปบทเรียน + แบบทดสอบหลังเรียน (Post-test) 5 ข้อ และรับเกียรติบัตรออนไลน์</td>
            <td>10 นาที</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="ac2-callout is-warn">
    <strong>กติกาการเรียนออนไลน์ 100% ในหลักสูตรนี้</strong>
    <ul class="ac2-list">
      <li>ผู้เรียนต้องเรียนตามลำดับทีละรายการจากต้นจนจบ ไม่สามารถข้ามไปยังบทเรียนถัดไปหรือแบบทดสอบหลังเรียนได้</li>
      <li><strong>วิดีโอการสอนทุกตอนห้ามกดข้ามหรือกรอไปข้างหน้า</strong> (สามารถกดหยุดพักและย้อนกลับไปดูทบทวนได้) เมื่อรับชมวิดีโอจนจบ ระบบจะบันทึกและเปิดบทเรียนถัดไปให้อัตโนมัติ</li>
      <li>แบบทดสอบก่อนเรียนใช้ประเมินความรู้พื้นฐาน (ไม่นำมาคิดเกณฑ์เกียรติบัตร) และเมื่อทำแบบทดสอบหลังเรียนผ่านเกณฑ์ <strong>80% ขึ้นไป (4 จาก 5 ข้อ)</strong> จะสามารถดาวน์โหลดเกียรติบัตรออนไลน์ได้ทันที</li>
    </ul>
  </div>
</div>
HTML;

    $htmlLesson1 = $style . <<<'HTML'
<div class="ac2-wrap">
  <div class="ac2-hero">
    <div class="ac2-badges">
      <span class="ac2-badge">เรื่องที่ 1</span>
      <span class="ac2-badge">ใบความรู้ประกอบการเรียน</span>
    </div>
    <h3>การวิเคราะห์ชุมชนด้วยเทคนิค SWOT</h3>
    <p>ก่อนเริ่มต้นค้าขายหรือประกอบอาชีพ การรู้จักชุมชนของตนเองอย่างรอบด้านคือก้าวแรกที่ช่วยลดความเสี่ยงและสร้างโอกาสสำเร็จได้จริง</p>
  </div>

  <div class="ac2-card">
    <h4>1. ประเภทของอาชีพในชุมชน</h4>
    <div class="ac2-grid-2">
      <div class="ac2-mini">
        <strong>อาชีพประกอบการเอง (ผู้ประกอบการอิสระ)</strong>
        <p>เป็นผู้ลงทุน วางแผน บริหารจัดการ และดำเนินกิจการด้วยตนเอง เช่น เจ้าของร้านขายของชำ ร้านตัดผม ร้านอาหารตามสั่ง ผู้ปลูกผักปลอดสาร หรือกลุ่มแปรรูปขนมพื้นบ้าน</p>
      </div>
      <div class="ac2-mini">
        <strong>อาชีพรับจ้าง</strong>
        <p>ทำงานให้หน่วยงาน บริษัท หรือนายจ้างเพื่อรับค่าจ้างหรือเงินเดือนเป็นประจำ เช่น พนักงานโรงงาน พนักงานต้อนรับโรงแรม หรือลูกจ้างรายวันเก็บผลผลิต</p>
      </div>
    </div>
  </div>

  <div class="ac2-card">
    <h4>2. การสำรวจและเก็บข้อมูลชุมชน 5 ด้าน</h4>
    <p>การวิเคราะห์ชุมชนที่ดีเริ่มจากการเก็บข้อมูลจริงในพื้นที่ด้วย <strong>3 วิธีหลัก</strong> ได้แก่ การสัมภาษณ์ผู้รู้/ผู้นำชุมชน การใช้แบบสอบถาม และการสังเกตสภาพแวดล้อมจริง โดยสำรวจให้ครบทั้ง 5 ด้าน:</p>
    <div class="ac2-steps">
      <div class="ac2-step"><span class="ac2-step-num">1</span><div><strong>ด้านประชากร</strong> — จำนวนคน ช่วงวัย อาชีพหลัก และกำลังซื้อของคนในหมู่บ้าน</div></div>
      <div class="ac2-step"><span class="ac2-step-num">2</span><div><strong>ด้านกายภาพและสิ่งแวดล้อม</strong> — แหล่งน้ำ พื้นที่เพาะปลูก วัตถุดิบธรรมชาติ และเส้นทางคมนาคม</div></div>
      <div class="ac2-step"><span class="ac2-step-num">3</span><div><strong>ด้านเศรษฐกิจ</strong> — รายได้ครัวเรือน ตลาดนัด ร้านค้าคู่แข่ง และสินค้าที่ขายดีในชุมชน</div></div>
      <div class="ac2-step"><span class="ac2-step-num">4</span><div><strong>ด้านศิลปวัฒนธรรมและภูมิปัญญา</strong> — สูตรอาหารพื้นบ้าน งานหัตถกรรม งานเทศกาลประจำท้องถิ่น</div></div>
      <div class="ac2-step"><span class="ac2-step-num">5</span><div><strong>ด้านความต้องการของชุมชน</strong> — สินค้าหรือบริการที่ชาวบ้านยังขาดแคลนและต้องการซื้อใช้เป็นประจำ</div></div>
    </div>
  </div>

  <div class="ac2-card">
    <h4>3. เทคนิคการวิเคราะห์ SWOT (4 องค์ประกอบสำคัญ)</h4>
    <div class="ac2-grid-4">
      <div class="ac2-mini ac2-swot-s">
        <strong>S — จุดแข็ง (Strengths)</strong>
        <p><em>ปัจจัยภายใน · ด้านบวก</em><br>ข้อได้เปรียบหรือของดีที่ชุมชน/เรามีอยู่แล้ว เช่น มีวัตถุดิบมะพร้าวสดในพื้นที่ มีฝีมือทำขนมอร่อย</p>
      </div>
      <div class="ac2-mini ac2-swot-w">
        <strong>W — จุดอ่อน (Weaknesses)</strong>
        <p><em>ปัจจัยภายใน · ด้านลบ</em><br>ข้อจำกัดภายในที่ควรปรับปรุง เช่น เงินทุนน้อย บรรจุภัณฑ์ยังไม่สวย หรือยังขาดทักษะขายออนไลน์</p>
      </div>
      <div class="ac2-mini ac2-swot-o">
        <strong>O — โอกาส (Opportunities)</strong>
        <p><em>ปัจจัยภายนอก · ด้านบวก</em><br>ปัจจัยภายนอกที่ช่วยหนุนกิจการ เช่น กระแสรักสุขภาพ ตลาดออนไลน์เข้าถึงง่าย หรือรัฐมีโครงการสนับสนุน</p>
      </div>
      <div class="ac2-mini ac2-swot-t">
        <strong>T — อุปสรรค (Threats)</strong>
        <p><em>ปัจจัยภายนอก · ด้านลบ</em><br>ความเสี่ยงภายนอกที่ควบคุมยาก เช่น สภาพอากาศแปรปรวน ราคาวัตถุดิบพุ่งสูง หรือมีคู่แข่งรายใหม่</p>
      </div>
    </div>
  </div>

  <div class="ac2-callout">
    <strong>เตรียมพร้อมรับชมวิดีโอถัดไป</strong>
    หลังอ่านใบความรู้จบแล้ว กดปุ่มด้านล่างเพื่อเข้าสู่วิดีโอการสอนหลัก <em>อช11002 ตอนที่ 3 เรื่อง การวิเคราะห์ชุมชน (ETV)</em> พร้อมกรณีศึกษาการทำน้ำมันมะพร้าวสกัดเย็น และคลิปสรุป SWOT จาก SET Thailand (รับชมจนจบโดยไม่สามารถกรอข้ามได้)
  </div>
</div>
HTML;

    $htmlActivitySwot = $style . <<<'HTML'
<div class="ac2-wrap" id="ac2-swot-activity">
  <div class="ac2-hero">
    <div class="ac2-badges">
      <span class="ac2-badge is-gold">กิจกรรมออนไลน์คั่นเวลา</span>
      <span class="ac2-badge">ทบทวนเรื่องที่ 1</span>
    </div>
    <h3>ฝึกจำแนก SWOT และค้นหา "ของดีในชุมชนของฉัน"</h3>
    <p>ลองฝึกแยกปัจจัย SWOT จากสถานการณ์จริง 4 ข้อ แล้วบันทึกจุดแข็งในชุมชนของคุณไว้ใช้ต่อยอดในใบงานแผนธุรกิจ 1 หน้า</p>
  </div>

  <div class="ac2-card">
    <h4>ส่วนที่ 1: มินิเกมฝึกจำแนก SWOT (ไม่คิดคะแนนเกียรติบัตร)</h4>
    <p>คลิกเลือกประเภทของข้อความแต่ละข้อ แล้วดูคำอธิบายทันที</p>
    <div class="ac2-steps" data-swot-quiz>
      <div class="ac2-mini" data-q="0" data-ans="S">
        <strong>1. ชุมชนของเรามีสูตรขนมพื้นบ้านดั้งเดิมที่อร่อยและใช้วัตถุดิบปลูกเองในหมู่บ้าน</strong>
        <div class="ac2-chip-row">
          <button type="button" class="ac2-chip" data-choice="S">S จุดแข็ง</button>
          <button type="button" class="ac2-chip" data-choice="W">W จุดอ่อน</button>
          <button type="button" class="ac2-chip" data-choice="O">O โอกาส</button>
          <button type="button" class="ac2-chip" data-choice="T">T อุปสรรค</button>
        </div>
        <div class="ac2-feedback" data-fb hidden></div>
      </div>

      <div class="ac2-mini" data-q="1" data-ans="W">
        <strong>2. ร้านของเรายังไม่มีบรรจุภัณฑ์ที่เก็บได้นาน และมีเงินทุนเริ่มต้นจำกัด</strong>
        <div class="ac2-chip-row">
          <button type="button" class="ac2-chip" data-choice="S">S จุดแข็ง</button>
          <button type="button" class="ac2-chip" data-choice="W">W จุดอ่อน</button>
          <button type="button" class="ac2-chip" data-choice="O">O โอกาส</button>
          <button type="button" class="ac2-chip" data-choice="T">T อุปสรรค</button>
        </div>
        <div class="ac2-feedback" data-fb hidden></div>
      </div>

      <div class="ac2-mini" data-q="2" data-ans="O">
        <strong>3. นักท่องเที่ยวและคนรักสุขภาพนิยมสั่งซื้อสินค้าชุมชนผ่านออนไลน์มากขึ้น</strong>
        <div class="ac2-chip-row">
          <button type="button" class="ac2-chip" data-choice="S">S จุดแข็ง</button>
          <button type="button" class="ac2-chip" data-choice="W">W จุดอ่อน</button>
          <button type="button" class="ac2-chip" data-choice="O">O โอกาส</button>
          <button type="button" class="ac2-chip" data-choice="T">T อุปสรรค</button>
        </div>
        <div class="ac2-feedback" data-fb hidden></div>
      </div>

      <div class="ac2-mini" data-q="3" data-ans="T">
        <strong>4. ช่วงหน้าฝนเกิดน้ำท่วมขังและราคาน้ำตาลกับน้ำมันพืชปรับตัวสูงขึ้น</strong>
        <div class="ac2-chip-row">
          <button type="button" class="ac2-chip" data-choice="S">S จุดแข็ง</button>
          <button type="button" class="ac2-chip" data-choice="W">W จุดอ่อน</button>
          <button type="button" class="ac2-chip" data-choice="O">O โอกาส</button>
          <button type="button" class="ac2-chip" data-choice="T">T อุปสรรค</button>
        </div>
        <div class="ac2-feedback" data-fb hidden></div>
      </div>
    </div>
  </div>

  <div class="ac2-card">
    <h4>ส่วนที่ 2: บันทึก "ของดี / จุดแข็งในชุมชนของฉัน" อย่างน้อย 1 อย่าง</h4>
    <p>ข้อความที่คุณบันทึกไว้ที่นี่ ระบบจะช่วยดึงไปเติมให้อัตโนมัติใน <strong>ใบงานแผนธุรกิจ 1 หน้า (ช่วงที่ 5)</strong></p>
    <div class="ac2-chip-row" data-strength-presets>
      <button type="button" class="ac2-chip" data-preset="มีวัตถุดิบเกษตรสดใหม่และปลอดสารในหมู่บ้าน">วัตถุดิบเกษตรสดใหม่</button>
      <button type="button" class="ac2-chip" data-preset="มีฝีมือทำขนมไทยและอาหารพื้นบ้านรสชาติอร่อย">ฝีมือขนม/อาหารพื้นบ้าน</button>
      <button type="button" class="ac2-chip" data-preset="ตั้งอยู่ใกล้ตลาดชุมชนและแหล่งท่องเที่ยว เดินทางสะดวก">ทำเลใกล้ตลาด/แหล่งท่องเที่ยว</button>
      <button type="button" class="ac2-chip" data-preset="คนในชุมชนสามัคคีและพร้อมช่วยกันผลิตสินค้า">แรงงานและเครือข่ายชุมชนเข้มแข็ง</button>
    </div>
    <div class="ac2-field">
      <label for="ac2-community-strength">จุดแข็งหรือของดีในชุมชนของฉันคือ:</label>
      <textarea id="ac2-community-strength" class="ac2-textarea" rows="3" placeholder="พิมพ์ของดีหรือจุดแข็งในชุมชนของคุณ เช่น มีกล้วยน้ำว้าปลูกมากในหมู่บ้าน หรือมีฝีมือตัดผมและบริการเป็นกันเอง..."></textarea>
    </div>
    <button type="button" class="ac2-btn" id="ac2-save-strength">บันทึกจุดแข็งชุมชนของฉัน</button>
    <div class="ac2-feedback is-ok" id="ac2-strength-status" hidden></div>
  </div>
</div>
<script>
(() => {
  const root = document.getElementById('ac2-swot-activity');
  if (!root) return;
  const explanations = {
    '0': 'ถูกต้อง! สูตรขนมและวัตถุดิบในหมู่บ้านเป็น "ปัจจัยภายในด้านบวก" จึงเป็นจุดแข็ง (Strengths)',
    '1': 'ถูกต้อง! บรรจุภัณฑ์และเงินทุนจำกัดเป็น "ปัจจัยภายในด้านลบ" ของกิจการเอง จึงเป็นจุดอ่อน (Weaknesses)',
    '2': 'ถูกต้อง! กระแสรักสุขภาพและพฤติกรรมผู้บริโภคเป็น "ปัจจัยภายนอกด้านบวก" จึงเป็นโอกาส (Opportunities)',
    '3': 'ถูกต้อง! น้ำท่วมและราคาวัตถุดิบในตลาดโลกเป็น "ปัจจัยภายนอกด้านลบ" จึงเป็นอุปสรรค (Threats)'
  };
  root.querySelectorAll('[data-swot-quiz] [data-q]').forEach((box) => {
    const q = box.getAttribute('data-q');
    const ans = box.getAttribute('data-ans');
    const fb = box.querySelector('[data-fb]');
    box.querySelectorAll('[data-choice]').forEach((btn) => {
      btn.addEventListener('click', () => {
        box.querySelectorAll('[data-choice]').forEach((b) => b.classList.remove('is-active'));
        btn.classList.add('is-active');
        const picked = btn.getAttribute('data-choice');
        fb.hidden = false;
        if (picked === ans) {
          fb.className = 'ac2-feedback is-ok';
          fb.textContent = explanations[q] || 'ถูกต้องครับ!';
        } else {
          fb.className = 'ac2-feedback is-err';
          fb.textContent = 'ยังไม่ใช่ครับ ลองดูว่าเป็นปัจจัยภายในหรือภายนอก และเป็นด้านบวกหรือด้านลบ แล้วลองเลือกอีกครั้ง';
        }
      });
    });
  });

  const STORAGE_KEY = 'sena_ac11002_ch2_strength';
  const input = document.getElementById('ac2-community-strength');
  const saveBtn = document.getElementById('ac2-save-strength');
  const status = document.getElementById('ac2-strength-status');
  try {
    const saved = window.localStorage.getItem(STORAGE_KEY);
    if (saved && input) input.value = saved;
  } catch (e) {}

  root.querySelectorAll('[data-preset]').forEach((chip) => {
    chip.addEventListener('click', () => {
      if (!input) return;
      input.value = chip.getAttribute('data-preset') || '';
      input.focus();
    });
  });

  saveBtn?.addEventListener('click', () => {
    const val = (input?.value || '').trim();
    if (!val) {
      status.hidden = false;
      status.className = 'ac2-feedback is-err';
      status.textContent = 'กรุณาพิมพ์หรือเลือกจุดแข็งในชุมชนของคุณอย่างน้อย 1 ข้อก่อนบันทึกครับ';
      return;
    }
    try { window.localStorage.setItem(STORAGE_KEY, val); } catch (e) {}
    status.hidden = false;
    status.className = 'ac2-feedback is-ok';
    status.textContent = 'บันทึกเรียบร้อยแล้ว! ข้อมูลนี้จะถูกเชื่อมต่อไปยังใบงานแผนธุรกิจ 1 หน้าในส่วนที่ 5 อัตโนมัติ พร้อมกดปุ่มด้านล่างเพื่อเรียนเรื่องถัดไปได้เลยครับ';
  });
})();
</script>
HTML;

    $htmlLesson2 = $style . <<<'HTML'
<div class="ac2-wrap">
  <div class="ac2-hero">
    <div class="ac2-badges">
      <span class="ac2-badge">เรื่องที่ 2</span>
      <span class="ac2-badge">ใบความรู้ประกอบการเรียน</span>
    </div>
    <h3>การกำหนดวิสัยทัศน์ พันธกิจ เป้าหมาย และกลยุทธ์</h3>
    <p>เมื่อรู้จุดแข็งและโอกาสของชุมชนจาก SWOT แล้ว ขั้นตอนต่อไปคือการตั้งเข็มทิศให้ธุรกิจเดินไปในทิศทางที่ชัดเจนและวัดผลได้</p>
  </div>

  <div class="ac2-card">
    <h4>4 เสาหลักของการวางทิศทางธุรกิจ</h4>
    <div class="ac2-grid-2">
      <div class="ac2-mini ac2-swot-o">
        <strong>1. วิสัยทัศน์ (Vision)</strong>
        <p><strong>"ภาพฝันในอนาคตที่อยากเป็น"</strong> ต้องระบุจุดประสงค์และกรอบเวลาชัดเจน เช่น <em>"เป็นร้านขนมพื้นบ้านคุณภาพดีที่เป็นของฝากประจำอำเภอภายใน 3 ปี"</em></p>
      </div>
      <div class="ac2-mini ac2-swot-s">
        <strong>2. พันธกิจ (Mission)</strong>
        <p><strong>"หน้าที่หรือสิ่งที่จะลงมือทำเพื่อไปให้ถึงวิสัยทัศน์"</strong> ตอบให้ได้ว่า ทำอะไร กับใคร ทำไม และอย่างไร เช่น <em>"ผลิตขนมสดใหม่ สะอาด ใช้วัตถุดิบเกษตรกรในชุมชน เพื่อส่งมอบให้ลูกค้าในท้องถิ่นและออนไลน์"</em></p>
      </div>
      <div class="ac2-mini ac2-swot-w">
        <strong>3. เป้าหมาย (Goal)</strong>
        <p><strong>"ผลสำเร็จเชิงปริมาณที่วัดผลเป็นตัวเลขได้"</strong> เช่น <em>"ขายขนมได้วันละ 50 กล่อง หรือมีรายได้สุทธิเดือนละ 12,000 บาท ภายใน 6 เดือน"</em></p>
      </div>
      <div class="ac2-mini">
        <strong>4. กลยุทธ์ (Strategy)</strong>
        <p><strong>"วิธีการหรือแนวทางดำเนินงานให้บรรลุเป้าหมาย"</strong> โดยคำนึงถึง<strong>หลักปรัชญาของเศรษฐกิจพอเพียง</strong> (พอประมาณ มีเหตุผล มีภูมิคุ้มกัน บนพื้นฐานความรู้และคุณธรรม)</p>
      </div>
    </div>
  </div>

  <div class="ac2-card">
    <h4>ตัวอย่างความเชื่อมโยง: กลุ่มปลูกผักอินทรีย์ชุมชน</h4>
    <div class="ac2-steps">
      <div class="ac2-step"><span class="ac2-step-num">V</span><div><strong>วิสัยทัศน์:</strong> เป็นแหล่งผลิตผักอินทรีย์ปลอดภัยอันดับหนึ่งของตำบลภายใน 2 ปี</div></div>
      <div class="ac2-step"><span class="ac2-step-num">M</span><div><strong>พันธกิจ:</strong> ปลูกผักปลอดสารเคมีด้วยปุ๋ยหมักชีวภาพ จำหน่ายราคายุติธรรมให้ครัวเรือนและโรงเรียนในพื้นที่</div></div>
      <div class="ac2-step"><span class="ac2-step-num">G</span><div><strong>เป้าหมาย:</strong> ส่งผักสดได้สัปดาห์ละ 150 กิโลกรัม สร้างรายได้เฉลี่ยให้สมาชิกเดือนละ 9,000 บาท</div></div>
      <div class="ac2-step"><span class="ac2-step-num">S</span><div><strong>กลยุทธ์:</strong> ปลูกผักหมุนเวียนหลายชนิดตามฤดูกาล ลดต้นทุนด้วยการทำปุ๋ยเอง และเปิดรับพรีออเดอร์ผ่านกลุ่มตลาดชุมชนออนไลน์</div></div>
    </div>
  </div>

  <div class="ac2-callout">
    <strong>จุดเน้นสำคัญที่มักออกสอบ</strong>
    จำง่ายๆ ว่า <strong>วิสัยทัศน์ = ภาพฝันในอนาคต</strong> ส่วน <strong>เป้าหมาย (Goal) = ผลสำเร็จเชิงปริมาณที่วัดเป็นตัวเลขได้จริง</strong> ต่อไปเชิญรับชมวิดีโอ อช11002 ตอนที่ 4 (ETV) และคลิปสรุปความเชื่อมโยงทั้ง 4 คำให้ครบถ้วนครับ
  </div>
</div>
HTML;

    $htmlLesson3 = $style . <<<'HTML'
<div class="ac2-wrap">
  <div class="ac2-hero">
    <div class="ac2-badges">
      <span class="ac2-badge">เรื่องที่ 3</span>
      <span class="ac2-badge">ใบความรู้ประกอบการเรียน</span>
    </div>
    <h3>การวางแผนปฏิบัติการ และการตรวจสอบความเป็นไปได้ 4 ด้าน</h3>
    <p>แผนธุรกิจที่ดีต้องแปลงเป็น "แผนปฏิบัติการ (Action Plan)" ที่ระบุขั้นตอนลงมือทำจริง และตรวจเช็กความพร้อมก่อนเริ่มลงทุน</p>
  </div>

  <div class="ac2-card">
    <h4>ขั้นตอนการวางแผนปฏิบัติการ (Action Plan)</h4>
    <div class="ac2-steps">
      <div class="ac2-step"><span class="ac2-step-num">1</span><div><strong>กำหนดสินค้า/บริการ และปริมาณการผลิต</strong> — ระบุว่าจะทำอะไรขาย วันละหรือสัปดาห์ละกี่ชิ้น ราคาขายและต้นทุนต่อหน่วยเท่าไร</div></div>
      <div class="ac2-step"><span class="ac2-step-num">2</span><div><strong>จัดระบบแรงงานและแหล่งวัตถุดิบ</strong> — แบ่งหน้าที่คนทำ คนขาย หาแหล่งซื้อวัตถุดิบที่สด คุ้มค่า และไม่ขาดตลาด</div></div>
      <div class="ac2-step"><span class="ac2-step-num">3</span><div><strong>เตรียมวัสดุอุปกรณ์และตารางเวลาทำงาน</strong> — จัดหาเครื่องมือที่จำเป็น กำหนดวันเริ่มผลิต วันขาย และวันสรุปบัญชีรายรับ–รายจ่าย</div></div>
    </div>
  </div>

  <div class="ac2-card">
    <h4>ตรวจสอบความเป็นไปได้ของแผน 4 ด้านก่อนลงมือทำจริง</h4>
    <div class="ac2-grid-4">
      <div class="ac2-mini ac2-swot-s">
        <strong>1. ด้านเงินทุน</strong>
        <p>มีเงินทุนตั้งต้นเพียงพอหรือไม่ ลงทุนแบบพอประมาณ ไม่ก่อหนี้เกินตัว และมีเงินสำรองหมุนเวียน</p>
      </div>
      <div class="ac2-mini ac2-swot-o">
        <strong>2. ด้านแรงงาน</strong>
        <p>มีคนลงมือทำหรือผู้ช่วยในครอบครัวเพียงพอ มีทักษะฝีมือพร้อมผลิตสินค้าได้ตรงเวลา</p>
      </div>
      <div class="ac2-mini ac2-swot-w">
        <strong>3. ด้านวัสดุอุปกรณ์</strong>
        <p>มีเครื่องมือและวัตถุดิบหาซื้อได้ง่ายในพื้นที่ ไม่ต้องรอสั่งไกลจนผลิตไม่ทันขาย</p>
      </div>
      <div class="ac2-mini ac2-swot-t">
        <strong>4. ด้านเวลาและขั้นตอน</strong>
        <p>ลำดับการทำงานชัดเจน เหมาะกับเวลาที่มีอยู่จริง สามารถผลิตและส่งมอบลูกค้าได้ทันกำหนด</p>
      </div>
    </div>
  </div>

  <div class="ac2-callout">
    <strong>เตรียมเข้าสู่วิดีโอเรื่องที่ 3</strong>
    กดปุ่มด้านล่างเพื่อรับชมวิดีโอ <em>การเขียนแผนปฏิบัติการ (สกร. จังหวัดนครปฐม)</em> และคลิป <em>สรุปแผนธุรกิจใน 1 หน้า</em> เพื่อเตรียมความพร้อมก่อนทำใบงานออนไลน์ในส่วนที่ 5 ครับ
  </div>
</div>
HTML;

    $htmlWorkshop = $style . <<<'HTML'
<div class="ac2-wrap" id="ac2-workshop">
  <div class="ac2-hero">
    <div class="ac2-badges">
      <span class="ac2-badge is-gold">Workshop ออนไลน์ 100%</span>
      <span class="ac2-badge">ช่วงที่ 5 · 20 นาที</span>
    </div>
    <h3>ใบงานออนไลน์: แผนธุรกิจฉบับย่อ 1 หน้า เพื่ออาชีพในชุมชนของฉัน</h3>
    <p>เลือกอาชีพที่สนใจ 1 อาชีพ แล้วออกแบบแผนธุรกิจฉบับย่อครบทั้ง 3 ส่วนผ่านหน้าเว็บนี้ได้ทันที พร้อมสร้างการ์ดสรุปแผนธุรกิจ 1 หน้าไว้คัดลอกหรือพิมพ์เก็บไว้ใช้งานจริง</p>
  </div>

  <div class="ac2-card">
    <h4>ความคืบหน้าใบงานของคุณ: <span id="ac2-progress-label">0%</span></h4>
    <div class="ac2-meter"><div class="ac2-meter-fill" id="ac2-meter-fill"></div></div>
    <p style="font-size:0.9rem;color:#475569;">เลือกอาชีพต้นแบบเพื่อเริ่มต้นเร็วขึ้น หรือพิมพ์อาชีพที่คุณสนใจเองได้เลย (ระบบบันทึกอัตโนมัติในเบราว์เซอร์ของคุณ)</p>
    <div class="ac2-chip-row" data-career-presets>
      <button type="button" class="ac2-chip" data-career="ขายขนมพื้นบ้านชุมชน">ขายขนมพื้นบ้าน</button>
      <button type="button" class="ac2-chip" data-career="ปลูกผักปลอดสารพิษจำหน่าย">ปลูกผักปลอดสาร</button>
      <button type="button" class="ac2-chip" data-career="ร้านตัดผมและบริการชุมชน">ร้านตัดผมชุมชน</button>
      <button type="button" class="ac2-chip" data-career="ร้านอาหารตามสั่งเพื่อสุขภาพ">ขายอาหารตามสั่ง</button>
      <button type="button" class="ac2-chip" data-career="แปรรูปน้ำมันมะพร้าวสกัดเย็น">น้ำมันมะพร้าวสกัดเย็น</button>
    </div>
    <div class="ac2-field">
      <label for="wp-career">ชื่ออาชีพ / ร้านค้าที่ฉันสนใจ:</label>
      <input id="wp-career" class="ac2-input" type="text" placeholder="เช่น ร้านขนมไทยยายน้อย หรือ กลุ่มผักสลัดปลอดสารบ้านเสนา">
    </div>
  </div>

  <div class="ac2-card">
    <h4>ส่วนที่ 1: วิเคราะห์ชุมชนและกิจการด้วย SWOT (อย่างละ 1 ข้อ)</h4>
    <div class="ac2-grid-2">
      <div class="ac2-field">
        <label for="wp-s">S — จุดแข็ง (Strengths)</label>
        <textarea id="wp-s" class="ac2-textarea" rows="2" placeholder="ข้อดีที่เรามี เช่น สูตรอร่อย วัตถุดิบสดในหมู่บ้าน"></textarea>
      </div>
      <div class="ac2-field">
        <label for="wp-w">W — จุดอ่อน (Weaknesses)</label>
        <textarea id="wp-w" class="ac2-textarea" rows="2" placeholder="ข้อจำกัดที่ต้องปรับปรุง เช่น ทุนเริ่มต้นน้อย ยังไม่มีเพจขายออนไลน์"></textarea>
      </div>
      <div class="ac2-field">
        <label for="wp-o">O — โอกาส (Opportunities)</label>
        <textarea id="wp-o" class="ac2-textarea" rows="2" placeholder="ปัจจัยภายนอกที่ช่วยหนุน เช่น ลูกค้านิยมสั่งออนไลน์ มีตลาดนัดชุมชน"></textarea>
      </div>
      <div class="ac2-field">
        <label for="wp-t">T — อุปสรรค (Threats)</label>
        <textarea id="wp-t" class="ac2-textarea" rows="2" placeholder="ความเสี่ยงภายนอก เช่น ราคาวัตถุดิบขึ้น หรือฝนตกทำให้ลูกค้าออกบ้านน้อย"></textarea>
      </div>
    </div>
  </div>

  <div class="ac2-card">
    <h4>ส่วนที่ 2: กำหนดทิศทางธุรกิจ (วิสัยทัศน์ · พันธกิจ · เป้าหมาย · กลยุทธ์)</h4>
    <div class="ac2-grid-2">
      <div class="ac2-field">
        <label for="wp-vision">วิสัยทัศน์ (อยากให้ร้าน/อาชีพเป็นอย่างไรใน 1–3 ปีข้างหน้า)</label>
        <textarea id="wp-vision" class="ac2-textarea" rows="2" placeholder="เช่น เป็นร้านขนมไทยคุณภาพดีประจำตำบลภายใน 2 ปี"></textarea>
      </div>
      <div class="ac2-field">
        <label for="wp-mission">พันธกิจ (สิ่งที่จะลงมือทำเพื่อลูกค้าและชุมชน)</label>
        <textarea id="wp-mission" class="ac2-textarea" rows="2" placeholder="เช่น ผลิตขนมสดสะอาดทุกวัน ใช้วัตถุดิบจากเกษตรกรในหมู่บ้าน"></textarea>
      </div>
      <div class="ac2-field">
        <label for="wp-goal">เป้าหมายเชิงตัวเลข (วัดผลได้จริง)</label>
        <textarea id="wp-goal" class="ac2-textarea" rows="2" placeholder="เช่น ขายได้วันละ 40 กล่อง หรือมีรายได้เดือนละ 10,000 บาท"></textarea>
      </div>
      <div class="ac2-field">
        <label for="wp-strategy">กลยุทธ์ (วิธีทำให้สำเร็จแบบพอเพียง)</label>
        <textarea id="wp-strategy" class="ac2-textarea" rows="2" placeholder="เช่น รับพรีออเดอร์ล่วงหน้าเพื่อลดของเหลือ และจัดชุดชิมราคาประหยัด"></textarea>
      </div>
    </div>
  </div>

  <div class="ac2-card">
    <h4>ส่วนที่ 3: สิ่งที่ต้องเตรียมลงมือทำ (ตรวจสอบความเป็นไปได้ 4 ด้าน)</h4>
    <div class="ac2-grid-2">
      <div class="ac2-field">
        <label for="wp-capital">1. เงินทุนเบื้องต้น</label>
        <input id="wp-capital" class="ac2-input" type="text" placeholder="เช่น ใช้เงินออมเริ่มต้น 2,500 บาท">
      </div>
      <div class="ac2-field">
        <label for="wp-labor">2. แรงงาน / ผู้ช่วย</label>
        <input id="wp-labor" class="ac2-input" type="text" placeholder="เช่น ทำเองร่วมกับคนในครอบครัว 2 คน">
      </div>
      <div class="ac2-field">
        <label for="wp-materials">3. วัตถุดิบและวัสดุอุปกรณ์</label>
        <input id="wp-materials" class="ac2-input" type="text" placeholder="เช่น แป้ง กะทิ กล่องบรรจุภัณฑ์ และเตาแก๊สที่มีอยู่แล้ว">
      </div>
      <div class="ac2-field">
        <label for="wp-timeline">4. ระยะเวลาและขั้นตอนเริ่มทำ</label>
        <input id="wp-timeline" class="ac2-input" type="text" placeholder="เช่น สัปดาห์ที่ 1 ทดลองสูตร สัปดาห์ที่ 2 เปิดรับออเดอร์ในชุมชน">
      </div>
    </div>

    <div class="ac2-actions">
      <button type="button" class="ac2-btn" id="wp-generate">สร้างการ์ดสรุปแผนธุรกิจ 1 หน้า</button>
      <button type="button" class="ac2-btn is-outline" id="wp-fill-example">ดูตัวอย่างการกรอก</button>
      <button type="button" class="ac2-btn is-outline" id="wp-clear">ล้างข้อมูล</button>
    </div>
    <div id="wp-status" class="ac2-feedback is-ok" hidden></div>
  </div>

  <div class="ac2-plan-preview" id="wp-preview" hidden>
    <h4 style="margin:0 0 0.5rem;color:#06344b;">แผนธุรกิจฉบับย่อ 1 หน้า: <span id="pv-career"></span></h4>
    <div class="ac2-grid-2" style="margin-top:0.75rem;">
      <div class="ac2-mini ac2-swot-s"><strong>จุดแข็ง (S)</strong><p id="pv-s"></p></div>
      <div class="ac2-mini ac2-swot-w"><strong>จุดอ่อน (W)</strong><p id="pv-w"></p></div>
      <div class="ac2-mini ac2-swot-o"><strong>โอกาส (O)</strong><p id="pv-o"></p></div>
      <div class="ac2-mini ac2-swot-t"><strong>อุปสรรค (T)</strong><p id="pv-t"></p></div>
    </div>
    <div class="ac2-grid-2" style="margin-top:0.85rem;">
      <div class="ac2-mini"><strong>วิสัยทัศน์ (Vision)</strong><p id="pv-vision"></p></div>
      <div class="ac2-mini"><strong>พันธกิจ (Mission)</strong><p id="pv-mission"></p></div>
      <div class="ac2-mini"><strong>เป้าหมาย (Goal)</strong><p id="pv-goal"></p></div>
      <div class="ac2-mini"><strong>กลยุทธ์ (Strategy)</strong><p id="pv-strategy"></p></div>
    </div>
    <div class="ac2-grid-4" style="margin-top:0.85rem;">
      <div class="ac2-mini"><strong>เงินทุน</strong><p id="pv-capital"></p></div>
      <div class="ac2-mini"><strong>แรงงาน</strong><p id="pv-labor"></p></div>
      <div class="ac2-mini"><strong>วัสดุอุปกรณ์</strong><p id="pv-materials"></p></div>
      <div class="ac2-mini"><strong>เวลาและขั้นตอน</strong><p id="pv-timeline"></p></div>
    </div>
    <div class="ac2-actions">
      <button type="button" class="ac2-btn" id="wp-copy">คัดลอกข้อความแผนธุรกิจ</button>
      <button type="button" class="ac2-btn is-outline" id="wp-print">พิมพ์ / บันทึกเป็น PDF</button>
    </div>
  </div>
</div>
<script>
(() => {
  const root = document.getElementById('ac2-workshop');
  if (!root) return;
  const PLAN_KEY = 'sena_ac11002_ch2_plan_v1';
  const STRENGTH_KEY = 'sena_ac11002_ch2_strength';
  const fields = ['career','s','w','o','t','vision','mission','goal','strategy','capital','labor','materials','timeline'];
  const el = (id) => document.getElementById(id);

  const readState = () => {
    const data = {};
    fields.forEach((f) => { data[f] = (el('wp-' + f)?.value || '').trim(); });
    return data;
  };

  const updateMeter = () => {
    const data = readState();
    const filled = fields.filter((f) => data[f].length > 0).length;
    const pct = Math.round((filled / fields.length) * 100);
    const bar = el('ac2-meter-fill');
    const lbl = el('ac2-progress-label');
    if (bar) bar.style.width = pct + '%';
    if (lbl) lbl.textContent = pct + '% (' + filled + '/' + fields.length + ' ช่อง)';
    try { window.localStorage.setItem(PLAN_KEY, JSON.stringify(data)); } catch (e) {}
  };

  const renderPreview = () => {
    const data = readState();
    fields.forEach((f) => {
      const target = el('pv-' + f);
      if (target) target.textContent = data[f] || '— (ยังไม่ได้กรอก)';
    });
    const preview = el('wp-preview');
    if (preview) {
      preview.hidden = false;
      preview.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    const status = el('wp-status');
    if (status) {
      status.hidden = false;
      status.className = 'ac2-feedback is-ok';
      status.textContent = 'สร้างการ์ดสรุปแผนธุรกิจฉบับย่อ 1 หน้าเรียบร้อยแล้ว! เมื่อตรวจสอบครบถ้วน กดปุ่ม "เรียนจบแล้ว ไปขั้นต่อไป" ด้านล่างเพื่อเข้าสู่ช่วงสรุปและแบบทดสอบหลังเรียนได้เลยครับ';
    }
  };

  try {
    const savedRaw = window.localStorage.getItem(PLAN_KEY);
    if (savedRaw) {
      const parsed = JSON.parse(savedRaw);
      fields.forEach((f) => { if (parsed && typeof parsed[f] === 'string' && el('wp-' + f)) el('wp-' + f).value = parsed[f]; });
    }
    const savedStrength = window.localStorage.getItem(STRENGTH_KEY);
    if (savedStrength && el('wp-s') && !el('wp-s').value.trim()) {
      el('wp-s').value = savedStrength;
    }
  } catch (e) {}

  fields.forEach((f) => {
    el('wp-' + f)?.addEventListener('input', updateMeter);
  });

  root.querySelectorAll('[data-career]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (el('wp-career')) {
        el('wp-career').value = btn.getAttribute('data-career') || '';
        updateMeter();
      }
    });
  });

  el('wp-fill-example')?.addEventListener('click', () => {
    const sample = {
      career: 'ร้านขนมกล้วยและขนมพื้นบ้านชุมชน',
      s: 'มีกล้วยน้ำว้าและมะพร้าวสดจากสวนในหมู่บ้าน และมีสูตรขนมดั้งเดิมรสชาติอร่อย',
      w: 'มีเงินทุนเริ่มต้นจำกัด และยังไม่มีบรรจุภัณฑ์ที่เก็บได้หลายวัน',
      o: 'คนในชุมชนและกลุ่มตลาดนัดออนไลน์นิยมซื้อขนมไทยสดใหม่เป็นของว่างและของฝาก',
      t: 'ช่วงหน้าฝนวัตถุดิบบางชนิดราคาสูงขึ้น และมีร้านขนมในตลาดใกล้เคียง',
      vision: 'เป็นร้านขนมพื้นบ้านคุณภาพดีและปลอดภัยที่เป็นที่รู้จักในอำเภอภายใน 2 ปี',
      mission: 'ผลิตขนมไทยสดใหม่ สะอาด ราคาย่อมเยา ใช้วัตถุดิบเกษตรกรในชุมชนทุกวัน',
      goal: 'จำหน่ายได้วันละ 40 กล่อง สร้างรายได้สุทธิไม่น้อยกว่าเดือนละ 10,000 บาท ภายใน 6 เดือน',
      strategy: 'เปิดรับสั่งจองล่วงหน้าผ่านกลุ่มชุมชนเพื่อลดของเหลือ และจัดชุดชิมราคาเข้าถึงง่าย',
      capital: 'เงินออมตั้งต้น 2,000 บาท (หมุนเวียนซื้อวัตถุดิบรายวัน)',
      labor: 'ทำเองและมีสมาชิกในครอบครัวช่วยบรรจุและจัดส่ง 2 คน',
      materials: 'กล้วยน้ำว้า มะพร้าว แป้ง กล่องใส และซึ้งนึ่งที่มีอยู่แล้วในบ้าน',
      timeline: 'สัปดาห์ที่ 1 ทดลองสูตรและคำนวณต้นทุน · สัปดาห์ที่ 2 เปิดรับออเดอร์และขายตลาดชุมชน'
    };
    fields.forEach((f) => { if (el('wp-' + f)) el('wp-' + f).value = sample[f]; });
    updateMeter();
    renderPreview();
  });

  el('wp-clear')?.addEventListener('click', () => {
    fields.forEach((f) => { if (el('wp-' + f)) el('wp-' + f).value = ''; });
    try { window.localStorage.removeItem(PLAN_KEY); } catch (e) {}
    if (el('wp-preview')) el('wp-preview').hidden = true;
    if (el('wp-status')) el('wp-status').hidden = true;
    updateMeter();
  });

  el('wp-generate')?.addEventListener('click', () => {
    updateMeter();
    renderPreview();
  });

  el('wp-copy')?.addEventListener('click', async () => {
    const d = readState();
    const lines = [
      '=== แผนธุรกิจฉบับย่อ 1 หน้า เพื่ออาชีพในชุมชนของฉัน ===',
      'อาชีพ/กิจการ: ' + (d.career || '-'),
      '',
      '[1. การวิเคราะห์ SWOT]',
      '- จุดแข็ง (S): ' + (d.s || '-'),
      '- จุดอ่อน (W): ' + (d.w || '-'),
      '- โอกาส (O): ' + (d.o || '-'),
      '- อุปสรรค (T): ' + (d.t || '-'),
      '',
      '[2. ทิศทางธุรกิจ]',
      '- วิสัยทัศน์ (Vision): ' + (d.vision || '-'),
      '- พันธกิจ (Mission): ' + (d.mission || '-'),
      '- เป้าหมาย (Goal): ' + (d.goal || '-'),
      '- กลยุทธ์ (Strategy): ' + (d.strategy || '-'),
      '',
      '[3. แผนปฏิบัติการและตรวจความเป็นไปได้ 4 ด้าน]',
      '- เงินทุน: ' + (d.capital || '-'),
      '- แรงงาน: ' + (d.labor || '-'),
      '- วัสดุอุปกรณ์: ' + (d.materials || '-'),
      '- ระยะเวลาและขั้นตอน: ' + (d.timeline || '-')
    ].join('\n');
    const status = el('wp-status');
    try {
      await navigator.clipboard.writeText(lines);
      if (status) {
        status.hidden = false;
        status.className = 'ac2-feedback is-ok';
        status.textContent = 'คัดลอกข้อความแผนธุรกิจ 1 หน้าลงคลิปบอร์ดแล้วครับ';
      }
    } catch (e) {
      if (status) {
        status.hidden = false;
        status.className = 'ac2-feedback is-err';
        status.textContent = 'เบราว์เซอร์ไม่อนุญาตให้คัดลอกอัตโนมัติ สามารถกดปุ่ม "พิมพ์ / บันทึกเป็น PDF" แทนได้ครับ';
      }
    }
  });

  el('wp-print')?.addEventListener('click', () => {
    const d = readState();
    const esc = (s) => String(s || '—').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const win = window.open('', '_blank', 'width=900,height=700');
    if (!win) { window.print(); return; }
    win.document.write(`<!doctype html><html lang="th"><head><meta charset="utf-8"><title>แผนธุรกิจฉบับย่อ 1 หน้า</title><style>body{font-family:Sarabun,sans-serif;padding:28px;color:#0f172a;line-height:1.6}h1{color:#06344b;margin:0 0 6px;font-size:22px}.sub{color:#475569;margin-bottom:18px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px}.box{border:1px solid #cbd5e1;border-radius:10px;padding:12px}.box b{display:block;color:#0f766e;margin-bottom:4px}</style></head><body><h1>แผนธุรกิจฉบับย่อ 1 หน้า: ${esc(d.career)}</h1><div class="sub">รายวิชา ทักษะการประกอบอาชีพ (อช11002) · บทที่ 2 การทำแผนธุรกิจเพื่อการเข้าสู่อาชีพ</div><div class="grid"><div class="box"><b>S — จุดแข็ง</b>${esc(d.s)}</div><div class="box"><b>W — จุดอ่อน</b>${esc(d.w)}</div><div class="box"><b>O — โอกาส</b>${esc(d.o)}</div><div class="box"><b>T — อุปสรรค</b>${esc(d.t)}</div></div><div class="grid"><div class="box"><b>วิสัยทัศน์ (Vision)</b>${esc(d.vision)}</div><div class="box"><b>พันธกิจ (Mission)</b>${esc(d.mission)}</div><div class="box"><b>เป้าหมาย (Goal)</b>${esc(d.goal)}</div><div class="box"><b>กลยุทธ์ (Strategy)</b>${esc(d.strategy)}</div></div><div class="grid"><div class="box"><b>1. เงินทุนเบื้องต้น</b>${esc(d.capital)}</div><div class="box"><b>2. แรงงาน / ผู้ช่วย</b>${esc(d.labor)}</div><div class="box"><b>3. วัตถุดิบและอุปกรณ์</b>${esc(d.materials)}</div><div class="box"><b>4. ระยะเวลาและขั้นตอน</b>${esc(d.timeline)}</div></div></body></html>`);
    win.document.close();
    win.focus();
    win.print();
  });

  updateMeter();
})();
</script>
HTML;

    $htmlSummary = $style . <<<'HTML'
<div class="ac2-wrap">
  <div class="ac2-hero">
    <div class="ac2-badges">
      <span class="ac2-badge">ช่วงที่ 6</span>
      <span class="ac2-badge is-gold">สรุปก่อนสอบหลังเรียน</span>
    </div>
    <h3>สรุปภาพรวม: จากการสำรวจชุมชน สู่แผนปฏิบัติการจริง</h3>
    <p>ทบทวนหัวใจสำคัญทั้ง 3 ขั้นตอนให้แม่นยำ ก่อนเข้าสู่แบบทดสอบหลังเรียน (Post-test) เพื่อรับเกียรติบัตรออนไลน์</p>
  </div>

  <div class="ac2-card">
    <h4>เส้นทาง 3 ขั้นตอนของการทำแผนธุรกิจเพื่อการเข้าสู่อาชีพ</h4>
    <div class="ac2-steps">
      <div class="ac2-step">
        <span class="ac2-step-num">1</span>
        <div>
          <strong>สำรวจและวิเคราะห์ชุมชน (SWOT Analysis)</strong><br>
          แยกแยะอาชีพประกอบการเองกับอาชีพรับจ้าง สำรวจข้อมูลชุมชน 5 ด้าน และวิเคราะห์จุดแข็ง (S) จุดอ่อน (W) โอกาส (O) อุปสรรค (T) เพื่อกำหนดแนวทางอาชีพให้เหมาะกับพื้นที่
        </div>
      </div>
      <div class="ac2-step">
        <span class="ac2-step-num">2</span>
        <div>
          <strong>ตั้งเข็มทิศธุรกิจ (วิสัยทัศน์ · พันธกิจ · เป้าหมาย · กลยุทธ์)</strong><br>
          วางภาพฝันในอนาคต (วิสัยทัศน์) ระบุสิ่งที่ต้องทำ (พันธกิจ) ตั้งผลสำเร็จเชิงตัวเลขที่วัดได้ (เป้าหมาย) และเลือกวิธีดำเนินงานที่สอดคล้องกับเศรษฐกิจพอเพียง (กลยุทธ์)
        </div>
      </div>
      <div class="ac2-step">
        <span class="ac2-step-num">3</span>
        <div>
          <strong>ลงมือทำจริงด้วยแผนปฏิบัติการ (Action Plan)</strong><br>
          กำหนดสินค้า ปริมาณผลิต แรงงาน วัตถุดิบ และตรวจสอบความเป็นไปได้ให้ครบทั้ง 4 ด้าน ได้แก่ <strong>เงินทุน แรงงาน วัสดุอุปกรณ์ และระยะเวลาดำเนินงาน</strong>
        </div>
      </div>
    </div>
  </div>

  <div class="ac2-callout">
    <strong>พร้อมทำแบบทดสอบหลังเรียน (Post-test) แล้ว!</strong>
    แบบทดสอบหลังเรียนมีจำนวน 5 ข้อ (สลับลำดับคำถามและตัวเลือก) หากได้คะแนนตั้งแต่ <strong>80% ขึ้นไป (4 จาก 5 ข้อ)</strong> ระบบจะออกเกียรติบัตรออนไลน์ให้ดาวน์โหลดได้ทันที กดปุ่มด้านล่างเพื่อเข้าทำแบบทดสอบครับ
  </div>
</div>
HTML;

    return [
        [
            'title' => 'ช่วงที่ 1 · ปฐมนิเทศ นำเข้าสู่บทเรียน และแบบทดสอบก่อนเรียน',
            'description' => 'ทำความเข้าใจโครงสร้างบทเรียนออนไลน์ ชมคลิปเปิดประเด็น และประเมินความรู้พื้นฐานก่อนเรียน (15 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'ภาพรวมหลักสูตรออนไลน์ และจุดประสงค์การเรียนรู้',
                    'content_type' => 'html',
                    'content' => $htmlOverview,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'คลิปเปิดประเด็น: "แผนธุรกิจ" การบ้านสำคัญสำหรับผู้ประกอบการ (THE MONEY COACH)',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=XfWHczf5lhY',
                    'allow_seek' => 0,
                    'duration' => 59,
                ],
                [
                    'type' => 'quiz_set',
                    'quiz_key' => 'pre',
                    'quiz_role' => 'pre',
                ],
            ],
        ],
        [
            'title' => 'ช่วงที่ 2 · เรื่องที่ 1 การวิเคราะห์ชุมชน (SWOT Analysis)',
            'description' => 'ศึกษาประเภทอาชีพ การสำรวจชุมชน 5 ด้าน เทคนิค SWOT พร้อมวิดีโอการสอนและกิจกรรมฝึกจำแนกออนไลน์ (30 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'ใบความรู้ที่ 1: ประเภทอาชีพ การสำรวจชุมชน 5 ด้าน และเทคนิค SWOT',
                    'content_type' => 'html',
                    'content' => $htmlLesson1,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอการสอนหลัก: อช11002 ตอนที่ 3 เรื่อง การวิเคราะห์ชุมชน (ETV)',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=ExuBtOJ1SCU',
                    'allow_seek' => 0,
                    'duration' => 1800,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอสรุปภาพรวม: SWOT Analysis เครื่องมือการพัฒนากลยุทธ์ (SET Thailand)',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=FkaCW00qMHk',
                    'allow_seek' => 0,
                    'duration' => 358,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'กิจกรรมออนไลน์คั่นเวลา: ฝึกจำแนก SWOT และสำรวจจุดแข็งชุมชนของฉัน',
                    'content_type' => 'html',
                    'content' => $htmlActivitySwot,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
            ],
        ],
        [
            'title' => 'ช่วงที่ 3 · เรื่องที่ 2 การกำหนดวิสัยทัศน์ พันธกิจ เป้าหมาย และกลยุทธ์',
            'description' => 'เรียนรู้การตั้งเข็มทิศธุรกิจชุมชนตามหลักปรัชญาของเศรษฐกิจพอเพียง พร้อมกรณีศึกษา (30 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'ใบความรู้ที่ 2: วิสัยทัศน์ พันธกิจ เป้าหมาย และกลยุทธ์',
                    'content_type' => 'html',
                    'content' => $htmlLesson2,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอการสอนหลัก: อช11002 ตอนที่ 4 เรื่อง การกำหนดวิสัยทัศน์ พันธกิจ เป้าหมาย กลยุทธ์ (ETV)',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=fZbcx_RNhXM',
                    'allow_seek' => 0,
                    'duration' => 1483,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอเสริมความเข้าใจ: วิสัยทัศน์ พันธกิจ เป้าหมาย กลยุทธ์ และแผนดำเนินการ',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=S43tzSyi62E',
                    'allow_seek' => 0,
                    'duration' => 551,
                ],
            ],
        ],
        [
            'title' => 'ช่วงที่ 4 · เรื่องที่ 3 การวางแผนปฏิบัติการ (Action Plan)',
            'description' => 'ศึกษาขั้นตอนเขียนแผนปฏิบัติการ การตรวจสอบความเป็นไปได้ 4 ด้าน และสรุปแผนธุรกิจใน 1 หน้า (15 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'ใบความรู้ที่ 3: การวางแผนปฏิบัติการ และตรวจความเป็นไปได้ 4 ด้าน',
                    'content_type' => 'html',
                    'content' => $htmlLesson3,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอการสอนหลัก: อช11002 ประถม การเขียนแผนปฏิบัติการ (สำนักงาน สกร. จังหวัดนครปฐม)',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=Y2PyMPPmb8k',
                    'allow_seek' => 0,
                    'duration' => 417,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอสรุปภาพรวม: สรุปแผนธุรกิจใน 1 หน้า ใครๆ ก็ทำได้',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=Erf1sxlaWv4',
                    'allow_seek' => 0,
                    'duration' => 174,
                ],
            ],
        ],
        [
            'title' => 'ช่วงที่ 5 · Workshop ออนไลน์: แผนธุรกิจฉบับย่อ 1 หน้า',
            'description' => 'ลงมือออกแบบแผนธุรกิจฉบับย่อ 1 หน้าสำหรับอาชีพในชุมชนของตนเองผ่านใบงานออนไลน์ (20 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'ใบงานออนไลน์: แผนธุรกิจฉบับย่อ 1 หน้า เพื่ออาชีพในชุมชนของฉัน',
                    'content_type' => 'html',
                    'content' => $htmlWorkshop,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
            ],
        ],
        [
            'title' => 'ช่วงที่ 6 · สรุปบทเรียน และแบบทดสอบหลังเรียน (Post-test)',
            'description' => 'ทบทวนสาระสำคัญทั้งบทเรียน ทำแบบทดสอบหลังเรียนผ่านเกณฑ์ 80% และรับเกียรติบัตรออนไลน์ (10 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'สรุปสาระสำคัญทั้งบทเรียน และเตรียมความพร้อมก่อนสอบหลังเรียน',
                    'content_type' => 'html',
                    'content' => $htmlSummary,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
                [
                    'type' => 'quiz_set',
                    'quiz_key' => 'post',
                    'quiz_role' => 'post',
                ],
            ],
        ],
    ];
}

function ac11002_ch2_quiz_questions(): array
{
    return [
        [
            'prompt' => 'ทำไมจึงต้องมีการวิเคราะห์ชุมชนก่อนเริ่มต้นประกอบอาชีพหรือทำธุรกิจ?',
            'choices' => [
                'เพื่อเอาเปรียบคู่แข่งในชุมชน',
                'เพื่อกำหนดเป้าหมายและแนวทางประกอบอาชีพได้อย่างเหมาะสมกับพื้นที่',
                'เพื่อขอเงินสนับสนุนจากภาครัฐเท่านั้น',
                'เพื่อเปลี่ยนอาชีพของคนในชุมชนทั้งหมด',
            ],
            'correct' => ['เพื่อกำหนดเป้าหมายและแนวทางประกอบอาชีพได้อย่างเหมาะสมกับพื้นที่'],
            'explanation' => 'การวิเคราะห์ชุมชนช่วยให้เข้าใจทรัพยากร ศักยภาพ และความต้องการของคนในพื้นที่ ทำให้กำหนดเป้าหมายและแนวทางประกอบอาชีพได้เหมาะสมกับบริบทชุมชน',
        ],
        [
            'prompt' => 'ข้อใดจัดเป็น "อาชีพประกอบการเอง"?',
            'choices' => [
                'พนักงานโรงงานผลิตชิ้นส่วน',
                'พนักงานต้อนรับโรงแรม',
                'เจ้าของร้านขายของชำและร้านตัดผม',
                'ลูกจ้างรายวันเก็บผลไม้',
            ],
            'correct' => ['เจ้าของร้านขายของชำและร้านตัดผม'],
            'explanation' => 'อาชีพประกอบการเองคืออาชีพที่ผู้ประกอบการลงทุน บริหารจัดการ และดำเนินกิจการด้วยตนเอง เช่น เจ้าของร้านขายของชำและร้านตัดผม ส่วนตัวเลือกอื่นเป็นอาชีพรับจ้าง',
        ],
        [
            'prompt' => 'ในการวิเคราะห์ SWOT ปัจจัยภายในชุมชนที่เป็น "ด้านบวก" และนำมาใช้ประโยชน์ได้ ตรงกับข้อใด?',
            'choices' => [
                'จุดแข็ง (Strengths)',
                'จุดอ่อน (Weaknesses)',
                'โอกาส (Opportunities)',
                'อุปสรรค (Threats)',
            ],
            'correct' => ['จุดแข็ง (Strengths)'],
            'explanation' => 'จุดแข็ง (Strengths: S) คือปัจจัยภายในด้านบวกที่เป็นข้อได้เปรียบของชุมชนหรือกิจการ ส่วนจุดอ่อนคือปัจจัยภายในด้านลบ ขณะที่โอกาสและอุปสรรคเป็นปัจจัยภายนอก',
        ],
        [
            'prompt' => 'ข้อใดกล่าวถึง "เป้าหมาย" (Goal) ในแผนธุรกิจได้ถูกต้องที่สุด?',
            'choices' => [
                'ภาพฝันในอนาคตที่ยังวัดผลไม่ได้',
                'ผลสำเร็จที่กำหนดชัดเจนในเชิงปริมาณและสามารถวัดผลได้',
                'ปัญหาจากสภาพอากาศหรือคู่แข่งภายนอก',
                'รายชื่อวัสดุอุปกรณ์ที่ต้องซื้อ',
            ],
            'correct' => ['ผลสำเร็จที่กำหนดชัดเจนในเชิงปริมาณและสามารถวัดผลได้'],
            'explanation' => 'เป้าหมาย (Goal) คือผลสำเร็จที่กำหนดไว้ชัดเจนในเชิงปริมาณและวัดผลได้จริง เช่น ยอดขายต่อวันหรือรายได้ต่อเดือน ส่วนภาพฝันในอนาคตคือวิสัยทัศน์',
        ],
        [
            'prompt' => 'การตรวจสอบแผนปฏิบัติการก่อนลงมือทำจริง ควรพิจารณาความเป็นไปได้ในเรื่องใด?',
            'choices' => [
                'เงินทุน แรงงาน วัสดุอุปกรณ์ และระยะเวลาดำเนินงาน',
                'เฉพาะชื่อร้านและสีป้ายโฆษณา',
                'เฉพาะยอดขายของร้านอื่นในจังหวัดอื่น',
                'ไม่จำเป็นต้องตรวจสอบ สามารถทำไปแก้ไปได้ทั้งหมด',
            ],
            'correct' => ['เงินทุน แรงงาน วัสดุอุปกรณ์ และระยะเวลาดำเนินงาน'],
            'explanation' => 'ก่อนลงมือปฏิบัติจริงต้องตรวจสอบความเป็นไปได้ของแผนให้ครบ 4 ด้าน ได้แก่ เงินทุน แรงงาน วัสดุอุปกรณ์ และระยะเวลาดำเนินงาน',
        ],
    ];
}

function ac11002_ch2_resolve_certificate_template(PDO $pdo): ?array
{
    $rows = $pdo->query(
        'SELECT * FROM certificate_settings
         WHERE background_image IS NOT NULL AND background_image <> ""
         ORDER BY updated_at DESC, id DESC
         LIMIT 10'
    )->fetchAll();

    $root = dirname(__DIR__);
    foreach ($rows as $row) {
        $bg = ltrim((string) ($row['background_image'] ?? ''), '/');
        if ($bg !== '' && is_file($root . '/' . $bg)) {
            return $row;
        }
    }

    return null;
}

function seed_ac11002_ch2_course(PDO $pdo): int
{
    $existingStmt = $pdo->prepare('SELECT id FROM courses WHERE title = ? LIMIT 1');
    $existingStmt->execute([AC11002_CH2_COURSE_TITLE]);
    $existingId = (int) $existingStmt->fetchColumn();
    if ($existingId > 0) {
        return $existingId;
    }

    $description = 'หลักสูตรออนไลน์ 100% รายวิชาทักษะการประกอบอาชีพ (อช11002) ระดับประถมศึกษา บทที่ 2 เรื่อง การทำแผนธุรกิจเพื่อการเข้าสู่อาชีพ (เวลาเรียนประมาณ 2 ชั่วโมง) ครอบคลุมการวิเคราะห์ชุมชนด้วยเทคนิค SWOT การกำหนดวิสัยทัศน์ พันธกิจ เป้าหมาย และกลยุทธ์ การวางแผนปฏิบัติการและการตรวจสอบความเป็นไปได้ 4 ด้าน พร้อมกิจกรรมและใบงานออนไลน์ออกแบบแผนธุรกิจฉบับย่อ 1 หน้า แบบทดสอบก่อนเรียน–หลังเรียน และเกียรติบัตรเมื่อผ่านเกณฑ์ (หมายเหตุ: วิดีโอทุกตอนระบบล็อกห้ามกดข้ามหรือกรอไปข้างหน้า)';
    $coverUrl = is_file(dirname(__DIR__) . '/' . AC11002_CH2_COVER_PATH) ? AC11002_CH2_COVER_PATH : '';
    $sectionsBlueprint = ac11002_ch2_curriculum_blueprint();
    $quizQuestions = ac11002_ch2_quiz_questions();

    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO courses (title, description, category, cover_url, pass_percent, allow_retake, shuffle_pre_choices, shuffle_post_choices, certificate_title, access_mode, is_published)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            AC11002_CH2_COURSE_TITLE,
            $description,
            'qualification_level',
            $coverUrl,
            80.00,
            1,
            1,
            1,
            'เกียรติบัตรการผ่านหลักสูตร',
            'login_required',
            1,
        ]);
        $courseId = (int) $pdo->lastInsertId();

        $quizSetIds = [];
        $insertSet = $pdo->prepare(
            'INSERT INTO quiz_sets (course_id, title, description, shuffle_questions, shuffle_choices)
             VALUES (?, ?, ?, ?, ?)'
        );
        $insertQ = $pdo->prepare(
            'INSERT INTO questions (course_id, quiz_type, question_type, prompt, choices, correct_answers, explanation, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $linkQ = $pdo->prepare(
            'INSERT INTO quiz_set_questions (quiz_set_id, question_id, sort_order) VALUES (?, ?, ?)'
        );

        $insertSet->execute([
            $courseId,
            'แบบทดสอบก่อนเรียน (Pre-test): การทำแผนธุรกิจเพื่อการเข้าสู่อาชีพ',
            'ประเมินความรู้พื้นฐานก่อนเริ่มเรียน จำนวน 5 ข้อ (ไม่นำมาคิดเกณฑ์เกียรติบัตร)',
            0,
            1,
        ]);
        $quizSetIds['pre'] = (int) $pdo->lastInsertId();

        $insertSet->execute([
            $courseId,
            'แบบทดสอบหลังเรียน (Post-test): การทำแผนธุรกิจเพื่อการเข้าสู่อาชีพ',
            'วัดผลสัมฤทธิ์หลังเรียน จำนวน 5 ข้อ สลับลำดับข้อและตัวเลือก เกณฑ์ผ่าน 80% ขึ้นไปเพื่อรับเกียรติบัตรออนไลน์',
            1,
            1,
        ]);
        $quizSetIds['post'] = (int) $pdo->lastInsertId();

        foreach (['pre', 'post'] as $quizType) {
            foreach ($quizQuestions as $idx => $q) {
                $sort = $idx + 1;
                $insertQ->execute([
                    $courseId,
                    $quizType,
                    'single_choice',
                    $q['prompt'],
                    json_encode($q['choices'], JSON_UNESCAPED_UNICODE),
                    json_encode($q['correct'], JSON_UNESCAPED_UNICODE),
                    $q['explanation'],
                    $sort,
                ]);
                $linkQ->execute([$quizSetIds[$quizType], (int) $pdo->lastInsertId(), $sort]);
            }
        }

        $insertSection = $pdo->prepare(
            'INSERT INTO curriculum_sections (course_id, title, description, sort_order) VALUES (?, ?, ?, ?)'
        );
        $insertLesson = $pdo->prepare(
            'INSERT INTO lessons (course_id, title, content_type, content, allow_seek, video_duration_seconds, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $insertItem = $pdo->prepare(
            'INSERT INTO curriculum_items (course_id, section_id, item_type, lesson_id, quiz_set_id, sort_order, requires_previous, quiz_role)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?)'
        );

        $lessonGlobalOrder = 0;
        foreach ($sectionsBlueprint as $secIdx => $sec) {
            $insertSection->execute([$courseId, $sec['title'], $sec['description'], ($secIdx + 1) * 10]);
            $sectionId = (int) $pdo->lastInsertId();

            foreach ($sec['items'] as $itemIdx => $item) {
                $itemOrder = ($itemIdx + 1) * 10;
                if ($item['type'] === 'lesson') {
                    $lessonGlobalOrder++;
                    $insertLesson->execute([
                        $courseId,
                        $item['title'],
                        $item['content_type'],
                        $item['content'],
                        (int) $item['allow_seek'],
                        $item['duration'],
                        $lessonGlobalOrder,
                    ]);
                    $insertItem->execute([$courseId, $sectionId, 'lesson', (int) $pdo->lastInsertId(), null, $itemOrder, 'auto']);
                } else {
                    $insertItem->execute([$courseId, $sectionId, 'quiz_set', null, $quizSetIds[$item['quiz_key']], $itemOrder, $item['quiz_role']]);
                }
            }
        }

        $tpl = ac11002_ch2_resolve_certificate_template($pdo);
        $certBody = "เพื่อแสดงว่าได้ผ่านการเรียนรู้ในหลักสูตร\n" . AC11002_CH2_COURSE_TITLE . "\nโดยผ่านแบบทดสอบหลังเรียนตามเกณฑ์ที่กำหนด";
        $certIssuer = CERTIFICATE_ISSUER;
        $certSigner = CERTIFICATE_SIGNATURE;
        $certTitle = 'เกียรติบัตรการผ่านหลักสูตร';
        $bgImage = null;
        $logoImage = null;
        $sigImage = null;
        $positions = default_certificate_positions();

        if ($tpl !== null) {
            $root = dirname(__DIR__);
            $bgImage = $tpl['background_image'] ?? null;
            $logoCandidate = ltrim((string) ($tpl['logo_image'] ?? ''), '/');
            $sigCandidate = ltrim((string) ($tpl['signature_image'] ?? ''), '/');
            $logoImage = ($logoCandidate !== '' && is_file($root . '/' . $logoCandidate)) ? $tpl['logo_image'] : null;
            $sigImage = ($sigCandidate !== '' && is_file($root . '/' . $sigCandidate)) ? $tpl['signature_image'] : null;
            $certIssuer = trim((string) ($tpl['issuer_name'] ?? $certIssuer)) ?: $certIssuer;
            $certSigner = trim((string) ($tpl['signature_name'] ?? $certSigner)) ?: $certSigner;
            $certTitle = trim((string) ($tpl['title_text'] ?? $certTitle)) ?: $certTitle;
            $positions = clean_certificate_positions((string) ($tpl['positions'] ?? ''));
            $positions['body']['text'] = $certBody;
            $positions['issuer']['text'] = $certIssuer;
        }

        $pdo->prepare(
            'INSERT INTO certificate_settings
                (course_id, background_image, logo_image, signature_image, issuer_name, signature_name, title_text, body_text, positions)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $courseId,
            $bgImage,
            $logoImage,
            $sigImage,
            $certIssuer,
            $certSigner,
            $certTitle,
            $certBody,
            json_encode($positions, JSON_UNESCAPED_UNICODE),
        ]);

        if ($startedTx) {
            $pdo->commit();
        }

        return $courseId;
    } catch (Throwable $exception) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
