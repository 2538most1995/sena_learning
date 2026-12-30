<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

const AC31002_MIGRATION_KEY = 'course-seed-ac31002-hs-v3';
const AC31002_LEGACY_PRIMARY_TITLE = 'ทักษะการประกอบอาชีพ (อช11002) : บทที่ 2 การทำแผนธุรกิจเพื่อการเข้าสู่อาชีพ';
const AC31002_COURSE_TITLE = 'ทักษะการขยายอาชีพ (อช31002) ระดับ ม.ปลาย : การจัดทำแผนธุรกิจเพื่อการขยายอาชีพ';
const AC31002_COVER_PATH = 'assets/images/courses/ac31002-business-plan-cover.webp';

function ensure_ac31002_course_seeded(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    ensure_learning_access_columns();
    ensure_course_quiz_shuffle_columns();
    ensure_curriculum_tables();
    ensure_lesson_video_settings_columns();

    ensure_database_migration(AC31002_MIGRATION_KEY, static function (PDO $pdo): void {
        seed_or_upgrade_ac31002_course($pdo);
    });

    $checked = true;
}

function ac31002_shared_styles(): string
{
    // Styles now live in assets/css/ac31002-workshop.css (loaded by lesson.php)
    // so sanitized lesson HTML never relies on inline <style> tags.
    return '';
}

function ac31002_curriculum_blueprint(): array
{
    $style = ac31002_shared_styles();

    $htmlOverview = $style . <<<'HTML'
<div class="ac3-wrap">
  <div class="ac3-hero">
    <div class="ac3-badges">
      <span class="ac3-badge">รายวิชา อช31002 · ระดับมัธยมศึกษาตอนปลาย (ม.ปลาย)</span>
      <span class="ac3-badge is-gold">เรียนออนไลน์ 100%</span>
      <span class="ac3-badge">เวลาเรียนประมาณ 2 ชั่วโมง</span>
    </div>
    <h3>การจัดทำแผนธุรกิจและแผนปฏิบัติการเพื่อการขยายอาชีพ</h3>
    <p>หลักสูตรออนไลน์ระดับมัธยมศึกษาตอนปลาย รายวิชาทักษะการขยายอาชีพ (อช31002) ครอบคลุมการพัฒนาระบบการขยายอาชีพตามแนวปรัชญาของเศรษฐกิจพอเพียง การวิเคราะห์สภาพแวดล้อมทางธุรกิจ (SWOT) การเขียนแผนธุรกิจ 6 องค์ประกอบหลัก การวิเคราะห์ความเป็นไปได้ และการขับเคลื่อนแผนปฏิบัติการ (Action Plan &amp; KPI) สู่ความมั่นคง</p>
  </div>

  <div class="ac3-card">
    <h4>จุดประสงค์การเรียนรู้ (ระดับ ม.ปลาย)</h4>
    <ol class="ac3-list">
      <li>วิเคราะห์องค์ประกอบของระบบการขยายอาชีพตามแนวปรัชญาของเศรษฐกิจพอเพียง และประเมินสภาพแวดล้อมทางธุรกิจด้วยเทคนิค <strong>SWOT Analysis</strong> ได้</li>
      <li>อธิบายโครงสร้างและจัดทำ <strong>แผนธุรกิจเพื่อการขยายอาชีพ</strong> ครบทั้ง 6 องค์ประกอบ (บทสรุปผู้บริหาร ทิศทางกลยุทธ์ SWOT แผนการตลาด 4Ps แผนการผลิต และแผนการเงิน/จุดคุ้มทุน) ได้</li>
      <li>วิเคราะห์ความเป็นไปได้ วาง <strong>แผนปฏิบัติการ (Action Plan &amp; KPI)</strong> และกำหนดแนวทางขับเคลื่อนธุรกิจเพื่อขยายอาชีพให้มีความมั่นคงได้</li>
    </ol>
  </div>

  <div class="ac3-card">
    <h4 id="ac3-schedule-heading">แผนการเรียนออนไลน์ตลอดหลักสูตร (รวมประมาณ 120 นาที)</h4>
    <div class="ac3-table-wrap" tabindex="0" role="region" aria-labelledby="ac3-schedule-heading">
      <table class="ac3-table">
        <thead>
          <tr>
            <th scope="col">ช่วงที่</th>
            <th scope="col">หัวข้อและกิจกรรมออนไลน์ (ระดับ ม.ปลาย อช31002)</th>
            <th scope="col">เวลาโดยประมาณ</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <th scope="row">ช่วงที่ 1</th>
            <td data-label="หัวข้อและกิจกรรมออนไลน์">ปฐมนิเทศ + คลิปเปิดประเด็น + แบบทดสอบก่อนเรียน (Pre-test) 10 ข้อ</td>
            <td data-label="เวลาโดยประมาณ" class="ac3-nowrap">15 นาที</td>
          </tr>
          <tr>
            <th scope="row">ช่วงที่ 2</th>
            <td data-label="หัวข้อและกิจกรรมออนไลน์">เรื่องที่ 1: ระบบการขยายอาชีพตามปรัชญาเศรษฐกิจพอเพียง + SWOT Analysis + วิดีโอ ETV ตอนที่ 10 + กิจกรรมวิเคราะห์ SWOT</td>
            <td data-label="เวลาโดยประมาณ" class="ac3-nowrap">35 นาที</td>
          </tr>
          <tr>
            <th scope="row">ช่วงที่ 3</th>
            <td data-label="หัวข้อและกิจกรรมออนไลน์">เรื่องที่ 2: โครงสร้างและองค์ประกอบ 6 ส่วนของแผนธุรกิจเพื่อการขยายอาชีพ + วิดีโอ ETV ตอนที่ 11 และคลิปสรุป อช31002</td>
            <td data-label="เวลาโดยประมาณ" class="ac3-nowrap">35 นาที</td>
          </tr>
          <tr>
            <th scope="row">ช่วงที่ 4</th>
            <td data-label="หัวข้อและกิจกรรมออนไลน์">เรื่องที่ 3: การวิเคราะห์ความเป็นไปได้ แผนปฏิบัติการ (Action Plan &amp; KPI) และการขับเคลื่อนแผนขยายธุรกิจ</td>
            <td data-label="เวลาโดยประมาณ" class="ac3-nowrap">15 นาที</td>
          </tr>
          <tr>
            <th scope="row">ช่วงที่ 5</th>
            <td data-label="หัวข้อและกิจกรรมออนไลน์">Workshop ออนไลน์: ใบงานออกแบบแผนธุรกิจและแผนปฏิบัติการเพื่อการขยายอาชีพฉบับย่อ 1 หน้า</td>
            <td data-label="เวลาโดยประมาณ" class="ac3-nowrap">10 นาที</td>
          </tr>
          <tr>
            <th scope="row">ช่วงที่ 6</th>
            <td data-label="หัวข้อและกิจกรรมออนไลน์">สรุปบทเรียน + แบบทดสอบหลังเรียน (Post-test) 10 ข้อ และรับเกียรติบัตรออนไลน์</td>
            <td data-label="เวลาโดยประมาณ" class="ac3-nowrap">10 นาที</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="ac3-callout is-warn">
    <strong>กติกาการเรียนออนไลน์ 100% ในหลักสูตรนี้</strong>
    <ul class="ac3-list">
      <li>ผู้เรียนต้องเรียนตามลำดับทีละรายการจากต้นจนจบ ไม่สามารถข้ามไปยังบทเรียนถัดไปหรือแบบทดสอบหลังเรียนได้</li>
      <li><strong>วิดีโอการสอนทุกตอนห้ามกดข้ามหรือกรอไปข้างหน้า</strong> (สามารถกดพักและย้อนกลับไปดูทบทวนได้) เมื่อรับชมวิดีโอจบ ระบบจะบันทึกและเปิดบทเรียนถัดไปให้อัตโนมัติ</li>
      <li>แบบทดสอบก่อนเรียนใช้ประเมินพื้นฐาน (ไม่นำมาคิดเกณฑ์เกียรติบัตร) และเมื่อทำแบบทดสอบหลังเรียนผ่านเกณฑ์ <strong>80% ขึ้นไป (8 จาก 10 ข้อ)</strong> จะสามารถดาวน์โหลดเกียรติบัตรออนไลน์ได้ทันที</li>
    </ul>
  </div>
</div>
HTML;

    $htmlLesson1 = $style . <<<'HTML'
<div class="ac3-wrap">
  <div class="ac3-hero">
    <div class="ac3-badges">
      <span class="ac3-badge">เรื่องที่ 1 · อช31002 ม.ปลาย</span>
      <span class="ac3-badge">บทที่ 6 · ระบบขยายอาชีพและ SWOT</span>
    </div>
    <h3>ระบบการขยายอาชีพตามปรัชญาเศรษฐกิจพอเพียง และการวิเคราะห์ SWOT</h3>
    <p>ในระดับมัธยมศึกษาตอนปลาย ผู้เรียนไม่ได้มองเพียงการเริ่มต้นอาชีพ แต่ต้องวิเคราะห์ศักยภาพเพื่อ "ขยายอาชีพ" ให้เติบโตอย่างมีเหตุผล สมดุล และรับมือความเปลี่ยนแปลงทางเศรษฐกิจและเทคโนโลยีได้</p>
  </div>

  <div class="ac3-card">
    <h4>1. เหตุใดผู้ประกอบการจึงต้องทบทวนและ "ขยายอาชีพ"</h4>
    <p>สภาพแวดล้อมทาง <strong>เศรษฐกิจ สังคม พฤติกรรมผู้บริโภค นวัตกรรม และเทคโนโลยี</strong> เปลี่ยนแปลงอย่างรวดเร็ว การขยายอาชีพจึงหมายถึงการพัฒนาต่อยอดกิจการเดิมให้มีประสิทธิภาพ เพิ่มมูลค่าสินค้าและบริการ ขยายช่องทางตลาด และยกระดับรายได้ให้มั่นคงยิ่งขึ้น</p>
    <div class="ac3-grid-3">
      <div class="ac3-mini ac3-swot-s">
        <strong>ระดับ 1 · พออยู่พอกิน</strong>
        <p>สร้างรายได้เลี้ยงดูตนเองและครอบครัวได้อย่างพอเพียง ลดรายจ่ายที่ไม่จำเป็น และพึ่งพาตนเองเป็นฐาน</p>
      </div>
      <div class="ac3-mini ac3-swot-o">
        <strong>ระดับ 2 · อยู่ดีมีสุข</strong>
        <p>พัฒนาคุณภาพสินค้า ยกระดับมาตรฐานการผลิตและตลาด จนมีรายได้สม่ำเสมอ มีเงินออม และคุณภาพชีวิตที่ดีขึ้น</p>
      </div>
      <div class="ac3-mini ac3-swot-w">
        <strong>ระดับ 3 · มั่งมีศรีสุข (ยั่งยืน)</strong>
        <p>ขยายธุรกิจด้วยแผนกลยุทธ์และเครือข่าย สร้างมูลค่าเพิ่ม เติบโตได้มั่นคง พร้อมแบ่งปันคืนสู่ชุมชน</p>
      </div>
    </div>
  </div>

  <div class="ac3-card">
    <h4>2. องค์ประกอบของระบบขยายอาชีพตามหลักปรัชญาของเศรษฐกิจพอเพียง</h4>
    <div class="ac3-steps">
      <div class="ac3-step"><span class="ac3-step-num">1</span><div><strong>ความมีเหตุผล (จุดเริ่มต้นของแผนธุรกิจ)</strong> — ใช้ข้อมูลสารสนเทศและการศึกษาความต้องการของตลาดอย่างรอบด้าน รู้ชัดว่าจะขยายอาชีพอะไร เพื่อใคร และเพราะเหตุใด</div></div>
      <div class="ac3-step"><span class="ac3-step-num">2</span><div><strong>ความพอประมาณ</strong> — ลงทุนและขยายกำลังการผลิตให้เหมาะสมกับทุน แรงงาน ทักษะ และขนาดตลาดจริง ไม่ขยายกิจการเกินกำลังจนเกิดหนี้สินล้นพ้นตัว</div></div>
      <div class="ac3-step"><span class="ac3-step-num">3</span><div><strong>การมีภูมิคุ้มกันที่ดีในตัว</strong> — กำหนดเป้าหมายให้สอดคล้องกับจุดแข็ง–จุดอ่อนของกิจการ มีแผนสำรองรองรับความเสี่ยงด้านต้นทุน ตลาด และสภาพอากาศ</div></div>
      <div class="ac3-step"><span class="ac3-step-num">4</span><div><strong>เงื่อนไขความรู้และคุณธรรม</strong> — รอบรู้ด้านการผลิต การตลาด การเงิน และเทคโนโลยี ควบคู่กับความซื่อสัตย์ สุจริต ขยัน ประหยัด อดทน และรับผิดชอบต่อผู้บริโภค</div></div>
    </div>
  </div>

  <div class="ac3-card">
    <h4>3. การวิเคราะห์สภาพแวดล้อมทางธุรกิจด้วย SWOT Analysis</h4>
    <div class="ac3-grid-4">
      <div class="ac3-mini ac3-swot-s">
        <strong>S — จุดแข็ง (Strengths)</strong>
        <p><em>ปัจจัยภายใน (ควบคุมได้) · ด้านบวก</em><br>ความได้เปรียบของกิจการ เช่น สูตร/คุณภาพสินค้าเด่น ต้นทุนวัตถุดิบต่ำ ฐานลูกค้าประจำเหนียวแน่น</p>
      </div>
      <div class="ac3-mini ac3-swot-w">
        <strong>W — จุดอ่อน (Weaknesses)</strong>
        <p><em>ปัจจัยภายใน (ควบคุมได้) · ด้านลบ</em><br>ข้อจำกัดภายในที่ต้องแก้ไขก่อนขยาย เช่น กำลังการผลิตไม่พอ บัญชีไม่เป็นระบบ หรือขาดทักษะการตลาดดิจิทัล</p>
      </div>
      <div class="ac3-mini ac3-swot-o">
        <strong>O — โอกาส (Opportunities)</strong>
        <p><em>ปัจจัยภายนอก · ด้านบวก</em><br>แรงหนุนจากภายนอก เช่น ตลาดอีคอมเมิร์ซเติบโต กระแสสินค้าเพื่อสุขภาพ/รักษ์โลก หรือมาตรการสนับสนุน SMEs</p>
      </div>
      <div class="ac3-mini ac3-swot-t">
        <strong>T — อุปสรรค (Threats)</strong>
        <p><em>ปัจจัยภายนอก · ด้านลบ</em><br>ความเสี่ยงภายนอกที่ต้องวางแผนรับมือ เช่น คู่แข่งรายใหม่ตัดราคา ต้นทุนพลังงาน/วัตถุดิบผันผวน หรือภัยธรรมชาติ</p>
      </div>
    </div>
  </div>

  <div class="ac3-callout">
    <strong>เตรียมพร้อมรับชมวิดีโอระดับ ม.ปลาย</strong>
    กดปุ่มด้านล่างเพื่อรับชมวิดีโอการสอนหลัก <em>ทักษะการขยายอาชีพ ม.ปลาย (อช31002) ตอนที่ 10 (ETV)</em> และคลิป <em>SWOT Analysis (SET Thailand)</em> ให้ครบถ้วน (ระบบล็อกห้ามกรอข้าม) ครับ
  </div>
</div>
HTML;

    $htmlActivitySwot = $style . <<<'HTML'
<div class="ac3-wrap" id="ac3-swot-activity">
  <div class="ac3-hero">
    <div class="ac3-badges">
      <span class="ac3-badge is-gold">กิจกรรมออนไลน์คั่นเวลา · ม.ปลาย</span>
      <span class="ac3-badge">ทบทวนเรื่องที่ 1</span>
    </div>
    <h3>ฝึกวิเคราะห์ SWOT สำหรับการขยายธุรกิจ และระบุจุดแข็งของกิจการฉัน</h3>
    <p>วิเคราะห์กรณีศึกษาการขยายธุรกิจ 4 สถานการณ์ แล้วบันทึกจุดแข็งของอาชีพที่คุณสนใจขยายต่อยอด เพื่อเชื่อมต่อไปยังใบงานแผนธุรกิจช่วงที่ 5 อัตโนมัติ</p>
  </div>

  <div class="ac3-card">
    <h4>ส่วนที่ 1: แบบฝึกหัดวิเคราะห์ SWOT ระดับ ม.ปลาย (ไม่คิดคะแนนเกียรติบัตร)</h4>
    <p>คลิกเลือกปัจจัยที่ตรงกับสถานการณ์แต่ละข้อ แล้วตรวจเหตุผลเชิงวิเคราะห์ทันที</p>
    <div class="ac3-steps" data-swot-quiz>
      <div class="ac3-mini" data-q="0" data-ans="S">
        <strong>1. กิจการมีมาตรฐานการผลิตที่สม่ำเสมอ ได้รับเครื่องหมาย อย. และมีลูกค้าประจำสั่งซื้อซ้ำต่อเนื่อง</strong>
        <div class="ac3-chip-row">
          <button type="button" class="ac3-chip" data-choice="S">S จุดแข็ง (ภายใน+)</button>
          <button type="button" class="ac3-chip" data-choice="W">W จุดอ่อน (ภายใน-)</button>
          <button type="button" class="ac3-chip" data-choice="O">O โอกาส (ภายนอก+)</button>
          <button type="button" class="ac3-chip" data-choice="T">T อุปสรรค (ภายนอก-)</button>
        </div>
        <div class="ac3-feedback" data-fb hidden></div>
      </div>

      <div class="ac3-mini" data-q="1" data-ans="W">
        <strong>2. กิจการยังไม่ได้แยกบัญชีเงินส่วนตัวกับบัญชีร้าน และมีกำลังการผลิตไม่ทันช่วงเทศกาล</strong>
        <div class="ac3-chip-row">
          <button type="button" class="ac3-chip" data-choice="S">S จุดแข็ง (ภายใน+)</button>
          <button type="button" class="ac3-chip" data-choice="W">W จุดอ่อน (ภายใน-)</button>
          <button type="button" class="ac3-chip" data-choice="O">O โอกาส (ภายนอก+)</button>
          <button type="button" class="ac3-chip" data-choice="T">T อุปสรรค (ภายนอก-)</button>
        </div>
        <div class="ac3-feedback" data-fb hidden></div>
      </div>

      <div class="ac3-mini" data-q="2" data-ans="O">
        <strong>3. แพลตฟอร์มค้าขายออนไลน์และบริการขนส่งควบคุมอุณหภูมิช่วยให้ส่งสินค้าชุมชนขายได้ทั่วประเทศ</strong>
        <div class="ac3-chip-row">
          <button type="button" class="ac3-chip" data-choice="S">S จุดแข็ง (ภายใน+)</button>
          <button type="button" class="ac3-chip" data-choice="W">W จุดอ่อน (ภายใน-)</button>
          <button type="button" class="ac3-chip" data-choice="O">O โอกาส (ภายนอก+)</button>
          <button type="button" class="ac3-chip" data-choice="T">T อุปสรรค (ภายนอก-)</button>
        </div>
        <div class="ac3-feedback" data-fb hidden></div>
      </div>

      <div class="ac3-mini" data-q="3" data-ans="T">
        <strong>4. คู่แข่งรายใหญ่เข้ามาทำสงครามราคา และต้นทุนบรรจุภัณฑ์กับค่าขนส่งปรับตัวสูงขึ้น</strong>
        <div class="ac3-chip-row">
          <button type="button" class="ac3-chip" data-choice="S">S จุดแข็ง (ภายใน+)</button>
          <button type="button" class="ac3-chip" data-choice="W">W จุดอ่อน (ภายใน-)</button>
          <button type="button" class="ac3-chip" data-choice="O">O โอกาส (ภายนอก+)</button>
          <button type="button" class="ac3-chip" data-choice="T">T อุปสรรค (ภายนอก-)</button>
        </div>
        <div class="ac3-feedback" data-fb hidden></div>
      </div>
    </div>
  </div>

  <div class="ac3-card">
    <h4>ส่วนที่ 2: บันทึก "จุดแข็งหลักของอาชีพ/ธุรกิจที่ฉันต้องการขยาย"</h4>
    <p>ข้อความที่บันทึกไว้ที่นี่จะถูกดึงไปเติมอัตโนมัติใน <strong>ใบงานแผนธุรกิจเพื่อการขยายอาชีพ 1 หน้า (ช่วงที่ 5)</strong></p>
    <div class="ac3-chip-row" data-strength-presets>
      <button type="button" class="ac3-chip" data-preset="มีวัตถุดิบคุณภาพจากแหล่งผลิตในพื้นที่ ต้นทุนแข่งขันได้ และควบคุมคุณภาพเองได้ทุกขั้นตอน">ควบคุมคุณภาพและต้นทุนวัตถุดิบได้</button>
      <button type="button" class="ac3-chip" data-preset="มีทักษะฝีมือเฉพาะทาง มีสูตร/บริการที่เป็นเอกลักษณ์ และมีฐานลูกค้าเดิมที่เชื่อมั่น">มีเอกลักษณ์และฐานลูกค้าประจำ</button>
      <button type="button" class="ac3-chip" data-preset="พร้อมประยุกต์ใช้สื่อออนไลน์และการขายผ่านช่องทางดิจิทัลเพื่อเข้าถึงลูกค้านอกพื้นที่">พร้อมขยายสู่ตลาดออนไลน์</button>
      <button type="button" class="ac3-chip" data-preset="มีเครือข่ายสมาชิกในชุมชนช่วยสนับสนุนการผลิตและการจัดส่งอย่างเป็นระบบ">มีเครือข่ายผลิตและส่งมอบเข้มแข็ง</button>
    </div>
    <div class="ac3-field">
      <label for="ac3-biz-strength">จุดแข็งสำคัญของกิจการ/อาชีพที่ฉันจะนำไปขยายต่อยอดคือ:</label>
      <textarea id="ac3-biz-strength" class="ac3-textarea" rows="3" placeholder="พิมพ์จุดแข็งของธุรกิจหรืออาชีพที่คุณสนใจขยาย เช่น มีสูตรอาหารแปรรูปเก็บได้นาน หรือมีทักษะงานช่าง/บริการที่ลูกค้าไว้วางใจ..."></textarea>
    </div>
    <button type="button" class="ac3-btn" id="ac3-save-strength">บันทึกจุดแข็งของธุรกิจฉัน</button>
    <div class="ac3-feedback is-ok" id="ac3-strength-status" hidden></div>
  </div>
</div>
HTML;

    $htmlLesson2 = $style . <<<'HTML'
<div class="ac3-wrap">
  <div class="ac3-hero">
    <div class="ac3-badges">
      <span class="ac3-badge">เรื่องที่ 2 · อช31002 ม.ปลาย</span>
      <span class="ac3-badge">บทที่ 6 · การจัดทำแผนธุรกิจเพื่อการขยายอาชีพ</span>
    </div>
    <h3>โครงสร้างและองค์ประกอบ 6 ส่วนของแผนธุรกิจ (Business Plan)</h3>
    <p>แผนธุรกิจคือเครื่องมือที่ผู้ประกอบการใช้กำหนดขั้นตอนและทิศทางการดำเนินธุรกิจอย่างเป็นระบบ ช่วยลดความเสี่ยงและใช้สื่อสารกับทีมงานหรือแหล่งเงินทุนได้อย่างมืออาชีพ</p>
  </div>

  <div class="ac3-card">
    <h4>6 องค์ประกอบสำคัญของแผนธุรกิจเพื่อการขยายอาชีพ</h4>
    <div class="ac3-grid-2">
      <div class="ac3-mini ac3-swot-o">
        <strong>1. บทสรุปผู้บริหาร (Executive Summary)</strong>
        <p>สรุปภาพรวม แนวคิด จุดเด่น และเป้าหมายของกิจการแบบกระชับ <strong>นิยมเขียนเป็นลำดับสุดท้าย แต่นำมาวางไว้หน้าแรกสุด</strong> ของเล่มแผนธุรกิจเพื่อให้ผู้อ่านหรือแหล่งทุนเข้าใจภาพรวมทันที</p>
      </div>
      <div class="ac3-mini ac3-swot-s">
        <strong>2. ข้อมูลกิจการและทิศทางกลยุทธ์</strong>
        <p>ระบุประวัติกิจการ <strong>วิสัยทัศน์ (Vision)</strong> ภาพอนาคตที่ต้องการไปถึง, <strong>พันธกิจ (Mission)</strong> ภารกิจที่ลงมือทำ, <strong>เป้าหมาย (Goal)</strong> ผลสำเร็จเชิงตัวเลขที่วัดผลได้ และ <strong>กลยุทธ์ (Strategy)</strong></p>
      </div>
      <div class="ac3-mini ac3-swot-w">
        <strong>3. การวิเคราะห์สถานการณ์ (SWOT Analysis)</strong>
        <p>สรุปจุดแข็ง จุดอ่อน (ปัจจัยภายใน) และโอกาส อุปสรรค (ปัจจัยภายนอก) เพื่อนำจุดแข็งมาคว้าโอกาสและปิดจุดอ่อนอย่างตรงจุด</p>
      </div>
      <div class="ac3-mini">
        <strong>4. แผนการตลาด (Marketing Plan &amp; 4Ps)</strong>
        <p>วิเคราะห์กลุ่มลูกค้าเป้าหมาย คู่แข่ง และวางส่วนประสมการตลาด <strong>4Ps</strong> ได้แก่ สินค้า (Product) ราคา (Price) ช่องทางจำหน่าย (Place/ออนไลน์) และการส่งเสริมการขาย (Promotion)</p>
      </div>
      <div class="ac3-mini">
        <strong>5. แผนการผลิต/บริการและการจัดการ</strong>
        <p>วางขั้นตอนการผลิตหรือบริการ การนำนวัตกรรมและเทคโนโลยีที่เหมาะสมมาช่วยเพิ่มประสิทธิภาพ การควบคุมคุณภาพ และการจัดโครงสร้างกำลังคน</p>
      </div>
      <div class="ac3-mini ac3-swot-t">
        <strong>6. แผนการเงิน (Financial Plan)</strong>
        <p>ประมาณการเงินลงทุน ต้นทุนคงที่และต้นทุนผันแปร ประมาณการรายรับ–รายจ่าย การคำนวณ <strong>จุดคุ้มทุน (Break-even Point)</strong> และระบบบัญชีธุรกิจที่แยกออกจากเงินส่วนตัว</p>
      </div>
    </div>
  </div>

  <div class="ac3-callout">
    <strong>จุดเน้นสำคัญสำหรับการสอบ อช31002 ม.ปลาย</strong>
    <ul class="ac3-list">
      <li><strong>บทสรุปผู้บริหาร</strong> = เขียนหลังสุด แต่วางหน้าแรกสุดของเล่มแผนธุรกิจ</li>
      <li><strong>แผนการตลาด</strong> = ดูแลเรื่องกลุ่มเป้าหมาย ราคา ช่องทางจำหน่าย และการส่งเสริมการขาย (4Ps)</li>
      <li><strong>แผนการเงิน</strong> = ดูแลต้นทุน รายรับ–รายจ่าย จุดคุ้มทุน และบัญชีธุรกิจ</li>
    </ul>
    ต่อไปเชิญรับชมวิดีโอ <em>อช31002 ม.ปลาย ตอนที่ 11 (ETV)</em> และคลิปสรุป <em>การทำแผนธุรกิจเพื่อการขยายอาชีพ</em> ให้ครบถ้วนครับ
  </div>
</div>
HTML;

    $htmlLesson3 = $style . <<<'HTML'
<div class="ac3-wrap">
  <div class="ac3-hero">
    <div class="ac3-badges">
      <span class="ac3-badge">เรื่องที่ 3 · อช31002 ม.ปลาย</span>
      <span class="ac3-badge">บทที่ 7 · แผนปฏิบัติการและการขับเคลื่อนธุรกิจ</span>
    </div>
    <h3>การวิเคราะห์ความเป็นไปได้ แผนปฏิบัติการ (Action Plan) และการขับเคลื่อนธุรกิจ</h3>
    <p>แผนธุรกิจจะเกิดผลจริงได้เมื่อผ่านการประเมินความเป็นไปได้ แปลงสู่ตารางแผนปฏิบัติการที่มีตัวชี้วัดชัดเจน และมีระบบควบคุมกำกับให้เดินตามกลยุทธ์</p>
  </div>

  <div class="ac3-card">
    <h4>1. การวิเคราะห์ความเป็นไปได้ก่อนขยายธุรกิจ</h4>
    <div class="ac3-grid-4">
      <div class="ac3-mini ac3-swot-o">
        <strong>ด้านการตลาด</strong>
        <p>มีความต้องการซื้อจริงเพียงพอต่อกำลังการผลิตที่ขยายเพิ่มหรือไม่ มีช่องทางเข้าถึงลูกค้าเป้าหมายชัดเจน</p>
      </div>
      <div class="ac3-mini ac3-swot-s">
        <strong>ด้านการผลิตและเทคโนโลยี</strong>
        <p>เครื่องมือ วัตถุดิบ แรงงาน และเทคโนโลยีรองรับปริมาณการผลิตที่เพิ่มขึ้นได้โดยยังคงมาตรฐานคุณภาพ</p>
      </div>
      <div class="ac3-mini ac3-swot-w">
        <strong>ด้านการเงินและความคุ้มทุน</strong>
        <p>มีแหล่งเงินทุนเหมาะสม ระยะเวลาคืนทุนและจุดคุ้มทุนสอดคล้องกับกระแสเงินสด ไม่สร้างภาระหนี้เกินตัว</p>
      </div>
      <div class="ac3-mini ac3-swot-t">
        <strong>ด้านการจัดการและความเสี่ยง</strong>
        <p>มีผู้รับผิดชอบ กฎระเบียบการทำงานที่ชัดเจน และมีแผนรองรับหากยอดขายหรือต้นทุนไม่เป็นไปตามคาด</p>
      </div>
    </div>
  </div>

  <div class="ac3-card">
    <h4 id="ac3-action-plan-heading">2. โครงสร้างตารางแผนปฏิบัติการ (Action Plan Matrix) 5 องค์ประกอบ</h4>
    <div class="ac3-table-wrap" tabindex="0" role="region" aria-labelledby="ac3-action-plan-heading">
      <table class="ac3-table">
        <thead>
          <tr>
            <th scope="col">องค์ประกอบ</th>
            <th scope="col">รายละเอียดที่ต้องระบุในแผน</th>
            <th scope="col">ตัวอย่างจริง (ขยายแบรนด์สินค้าชุมชน)</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <th scope="row">1. กิจกรรม / ขั้นตอน</th>
            <td data-label="รายละเอียดที่ต้องระบุในแผน">งานย่อยที่ต้องลงมือปฏิบัติจริงตามลำดับ</td>
            <td data-label="ตัวอย่างจริง (ขยายแบรนด์สินค้าชุมชน)">ออกแบบบรรจุภัณฑ์ใหม่และเปิดร้านค้าออนไลน์</td>
          </tr>
          <tr>
            <th scope="row">2. ระยะเวลา (Timeline)</th>
            <td data-label="รายละเอียดที่ต้องระบุในแผน">กำหนดวันเริ่มต้นและแล้วเสร็จชัดเจน</td>
            <td data-label="ตัวอย่างจริง (ขยายแบรนด์สินค้าชุมชน)">สัปดาห์ที่ 1–4 ของเดือนแรก</td>
          </tr>
          <tr>
            <th scope="row">3. ผู้รับผิดชอบ</th>
            <td data-label="รายละเอียดที่ต้องระบุในแผน">ระบุบุคคลหรือฝ่ายที่ดูแลงานแต่ละส่วน</td>
            <td data-label="ตัวอย่างจริง (ขยายแบรนด์สินค้าชุมชน)">ฝ่ายการตลาดและเจ้าของกิจการ</td>
          </tr>
          <tr>
            <th scope="row">4. งบประมาณ / ทรัพยากร</th>
            <td data-label="รายละเอียดที่ต้องระบุในแผน">ค่าใช้จ่าย เครื่องมือ และวัตถุดิบที่ใช้</td>
            <td data-label="ตัวอย่างจริง (ขยายแบรนด์สินค้าชุมชน)">งบออกแบบและผลิตฉลาก 4,500 บาท</td>
          </tr>
          <tr>
            <th scope="row">5. ตัวชี้วัดความสำเร็จ (KPI)</th>
            <td data-label="รายละเอียดที่ต้องระบุในแผน">ผลลัพธ์เชิงรูปธรรมที่วัดและประเมินได้</td>
            <td data-label="ตัวอย่างจริง (ขยายแบรนด์สินค้าชุมชน)">มียอดสั่งซื้อออนไลน์อย่างน้อย 120 ออเดอร์/เดือน</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="ac3-callout">
    <strong>การขับเคลื่อนและควบคุมแผนปฏิบัติการ</strong>
    ผู้ประกอบการต้องติดตามผลตามตัวชี้วัด (KPI) เปรียบเทียบผลงานจริงกับเป้าหมายอย่างสม่ำเสมอ จัดทำกฎระเบียบการปฏิบัติงานให้เป็นมาตรฐาน และปรับปรุงแผนทันทีเมื่อพบอุปสรรค ต่อไปเชิญรับชมวิดีโอจากสำนักงาน สกร. จังหวัดนครปฐม (ม.ปลาย) และคลิปสรุปแผนธุรกิจ 1 หน้าครับ
  </div>
</div>
HTML;

    $htmlWorkshop = $style . <<<'HTML'
<div class="ac3-wrap" id="ac3-workshop">
  <div class="ac3-hero">
    <div class="ac3-badges">
      <span class="ac3-badge is-gold">Workshop ออนไลน์ 100% · ระดับ ม.ปลาย</span>
      <span class="ac3-badge">ช่วงที่ 5 · ออกแบบแผนขยายอาชีพ</span>
    </div>
    <h3>ใบงานออนไลน์: แผนธุรกิจและแผนปฏิบัติการเพื่อการขยายอาชีพ (ฉบับย่อ 1 หน้า)</h3>
    <p>เลือกธุรกิจหรืออาชีพที่ต้องการพัฒนาขยายผล 1 กิจการ แล้วออกแบบแผนธุรกิจครบทั้ง SWOT ทิศทางกลยุทธ์ 4Ps แผนการเงิน และ Action Plan พร้อมตัวชี้วัด KPI ได้ทันทีบนหน้าเว็บนี้</p>
  </div>

  <div class="ac3-card">
    <h4>ความคืบหน้าใบงานของคุณ: <span id="ac3-progress-label">0%</span></h4>
    <div class="ac3-meter"><div class="ac3-meter-fill" id="ac3-meter-fill"></div></div>
    <p style="font-size:0.9rem;color:#475569;">เลือกกิจการต้นแบบระดับ ม.ปลาย หรือระบุกิจการของคุณเองได้เลย (ระบบบันทึกอัตโนมัติในเบราว์เซอร์)</p>
    <div class="ac3-chip-row" data-career-presets>
      <button type="button" class="ac3-chip" data-career="แบรนด์แปรรูปสินค้าเกษตรและอาหารพื้นถิ่นจำหน่ายออนไลน์">แปรรูปเกษตรขายออนไลน์</button>
      <button type="button" class="ac3-chip" data-career="ร้านกาแฟและเบเกอรี่โฮมเมดขยายสู่บริการจัดเบรก">กาแฟ-เบเกอรี่และจัดเบรก</button>
      <button type="button" class="ac3-chip" data-career="ฟาร์มผักปลอดสารมาตรฐาน GAP ส่งร้านอาหารและตลาดออนไลน์">ฟาร์มผักปลอดสารมาตรฐาน GAP</button>
      <button type="button" class="ac3-chip" data-career="บริการซ่อมบำรุงเครื่องใช้ไฟฟ้าและติดตั้งโซลาร์เซลล์ชุมชน">บริการช่าง/โซลาร์เซลล์</button>
    </div>
    <div class="ac3-field">
      <label for="wp3-career">ชื่อกิจการ / โครงการขยายอาชีพของฉัน:</label>
      <input id="wp3-career" class="ac3-input" type="text" placeholder="เช่น แบรนด์กล้วยอบน้ำผึ้งบรรจุซองสุญญากาศส่งขายทั่วประเทศ">
    </div>
  </div>

  <div class="ac3-card">
    <h4>ส่วนที่ 1: วิเคราะห์สถานการณ์ธุรกิจ (SWOT Analysis)</h4>
    <div class="ac3-grid-2">
      <div class="ac3-field">
        <label for="wp3-s">S — จุดแข็งภายในกิจการ (Strengths)</label>
        <textarea id="wp3-s" class="ac3-textarea" rows="2" placeholder="ข้อได้เปรียบที่เรามี เช่น สูตรเฉพาะ วัตถุดิบสด มาตรฐานสะอาด"></textarea>
      </div>
      <div class="ac3-field">
        <label for="wp3-w">W — จุดอ่อนภายในกิจการ (Weaknesses)</label>
        <textarea id="wp3-w" class="ac3-textarea" rows="2" placeholder="ข้อจำกัดที่ต้องปรับปรุง เช่น ระบบบัญชี กำลังผลิต หรือการตลาดออนไลน์"></textarea>
      </div>
      <div class="ac3-field">
        <label for="wp3-o">O — โอกาสจากภายนอก (Opportunities)</label>
        <textarea id="wp3-o" class="ac3-textarea" rows="2" placeholder="ปัจจัยหนุน เช่น เทรนด์รักสุขภาพ ช่องทางขายออนไลน์/ไลฟ์สด"></textarea>
      </div>
      <div class="ac3-field">
        <label for="wp3-t">T — อุปสรรคจากภายนอก (Threats)</label>
        <textarea id="wp3-t" class="ac3-textarea" rows="2" placeholder="ความเสี่ยง เช่น คู่แข่งตัดราคา ต้นทุนวัตถุดิบและค่าขนส่งผันผวน"></textarea>
      </div>
    </div>
  </div>

  <div class="ac3-card">
    <h4>ส่วนที่ 2: ทิศทางกลยุทธ์ และแผนการตลาด (4Ps)</h4>
    <div class="ac3-grid-2">
      <div class="ac3-field">
        <label for="wp3-vision">วิสัยทัศน์ (Vision · ภาพอนาคต 1–3 ปี)</label>
        <textarea id="wp3-vision" class="ac3-textarea" rows="2" placeholder="เช่น เป็นแบรนด์อาหารแปรรูปชุมชนที่ได้มาตรฐานและส่งขายออนไลน์ทั่วประเทศภายใน 3 ปี"></textarea>
      </div>
      <div class="ac3-field">
        <label for="wp3-goal">เป้าหมายเชิงปริมาณ (Goal · วัดผลได้)</label>
        <textarea id="wp3-goal" class="ac3-textarea" rows="2" placeholder="เช่น เพิ่มยอดขายเป็น 30,000 บาท/เดือน และมีตัวแทนจำหน่าย 5 รายภายใน 6 เดือน"></textarea>
      </div>
      <div class="ac3-field">
        <label for="wp3-marketing">แผนการตลาด 4Ps (สินค้า · ราคา · ช่องทาง · โปรโมชัน)</label>
        <textarea id="wp3-marketing" class="ac3-textarea" rows="2" placeholder="เช่น แพ็กเกจซิปล็อก 59 บาท ขายผ่าน Facebook/TikTok Shop และจัดโปรซื้อ 3 แถมค่าส่ง"></textarea>
      </div>
      <div class="ac3-field">
        <label for="wp3-sep">การประยุกต์หลักเศรษฐกิจพอเพียง (พอประมาณ · มีเหตุผล · มีภูมิคุ้มกัน)</label>
        <textarea id="wp3-sep" class="ac3-textarea" rows="2" placeholder="เช่น ขยายการผลิตตามยอดพรีออเดอร์ ใช้เงินทุนหมุนเวียนไม่กู้นอกระบบ และทำบัญชีรายรับ–รายจ่ายทุกวัน"></textarea>
      </div>
    </div>
  </div>

  <div class="ac3-card">
    <h4>ส่วนที่ 3: แผนปฏิบัติการ (Action Plan) การเงิน และตัวชี้วัด (KPI)</h4>
    <div class="ac3-grid-2">
      <div class="ac3-field">
        <label for="wp3-finance">1. งบประมาณ ต้นทุน และจุดคุ้มทุน</label>
        <input id="wp3-finance" class="ac3-input" type="text" placeholder="เช่น ลงทุนขยายเครื่องซีลและบรรจุภัณฑ์ 8,000 บาท คืนทุนเมื่อขายครบ 250 ซอง">
      </div>
      <div class="ac3-field">
        <label for="wp3-owner">2. ผู้รับผิดชอบและนวัตกรรม/ทรัพยากรที่ใช้</label>
        <input id="wp3-owner" class="ac3-input" type="text" placeholder="เช่น ทีมผลิต 2 คน + ฝ่ายการตลาดออนไลน์ 1 คน ใช้เครื่องอบลมร้อนและระบบรับออเดอร์ออนไลน์">
      </div>
      <div class="ac3-field">
        <label for="wp3-timeline">3. ระยะเวลาและขั้นตอนปฏิบัติ (Timeline)</label>
        <input id="wp3-timeline" class="ac3-input" type="text" placeholder="เช่น เดือนที่ 1 ปรับบรรจุภัณฑ์ · เดือนที่ 2 เปิดร้านออนไลน์ · เดือนที่ 3 ขยายตัวแทน">
      </div>
      <div class="ac3-field">
        <label for="wp3-kpi">4. ตัวชี้วัดความสำเร็จ (KPI)</label>
        <input id="wp3-kpi" class="ac3-input" type="text" placeholder="เช่น ยอดขายเพิ่มขึ้น 30% อัตราซื้อซ้ำไม่น้อยกว่า 40% และบันทึกบัญชีครบทุกเดือน">
      </div>
    </div>

    <div class="ac3-actions">
      <button type="button" class="ac3-btn" id="wp3-generate">สร้างการ์ดสรุปแผนธุรกิจ 1 หน้า</button>
      <button type="button" class="ac3-btn is-outline" id="wp3-fill-example">ดูตัวอย่างการกรอก (ม.ปลาย)</button>
      <button type="button" class="ac3-btn is-outline" id="wp3-clear">ล้างข้อมูล</button>
    </div>
    <div id="wp3-status" class="ac3-feedback is-ok" hidden></div>
  </div>

  <div class="ac3-plan-preview" id="wp3-preview" hidden>
    <h4 style="margin:0 0 0.5rem;color:#06344b;">แผนธุรกิจเพื่อการขยายอาชีพ 1 หน้า (อช31002 ม.ปลาย): <span id="pv3-career"></span></h4>
    <div class="ac3-grid-2" style="margin-top:0.75rem;">
      <div class="ac3-mini ac3-swot-s"><strong>จุดแข็ง (S)</strong><p id="pv3-s"></p></div>
      <div class="ac3-mini ac3-swot-w"><strong>จุดอ่อน (W)</strong><p id="pv3-w"></p></div>
      <div class="ac3-mini ac3-swot-o"><strong>โอกาส (O)</strong><p id="pv3-o"></p></div>
      <div class="ac3-mini ac3-swot-t"><strong>อุปสรรค (T)</strong><p id="pv3-t"></p></div>
    </div>
    <div class="ac3-grid-2" style="margin-top:0.85rem;">
      <div class="ac3-mini"><strong>วิสัยทัศน์ (Vision)</strong><p id="pv3-vision"></p></div>
      <div class="ac3-mini"><strong>เป้าหมายเชิงตัวเลข (Goal)</strong><p id="pv3-goal"></p></div>
      <div class="ac3-mini"><strong>แผนการตลาด (4Ps)</strong><p id="pv3-marketing"></p></div>
      <div class="ac3-mini"><strong>หลักเศรษฐกิจพอเพียง</strong><p id="pv3-sep"></p></div>
    </div>
    <div class="ac3-grid-4" style="margin-top:0.85rem;">
      <div class="ac3-mini"><strong>งบประมาณและจุดคุ้มทุน</strong><p id="pv3-finance"></p></div>
      <div class="ac3-mini"><strong>ผู้รับผิดชอบ/ทรัพยากร</strong><p id="pv3-owner"></p></div>
      <div class="ac3-mini"><strong>ระยะเวลา (Timeline)</strong><p id="pv3-timeline"></p></div>
      <div class="ac3-mini"><strong>ตัวชี้วัดความสำเร็จ (KPI)</strong><p id="pv3-kpi"></p></div>
    </div>
    <div class="ac3-actions">
      <button type="button" class="ac3-btn" id="wp3-copy">คัดลอกข้อความแผนธุรกิจ</button>
      <button type="button" class="ac3-btn is-outline" id="wp3-print">พิมพ์ / บันทึกเป็น PDF</button>
    </div>
  </div>
</div>
HTML;

    $htmlSummary = $style . <<<'HTML'
<div class="ac3-wrap">
  <div class="ac3-hero">
    <div class="ac3-badges">
      <span class="ac3-badge">ช่วงที่ 6 · อช31002 ม.ปลาย</span>
      <span class="ac3-badge is-gold">สรุปก่อนสอบหลังเรียน</span>
    </div>
    <h3>สรุปสาระสำคัญทั้งบทเรียน: การวางแผนและขับเคลื่อนธุรกิจเพื่อการขยายอาชีพ</h3>
    <p>ทบทวนความเชื่อมโยงครบทั้ง 4 ขั้นตอนให้แม่นยำ ก่อนเข้าทำแบบทดสอบหลังเรียน (Post-test) 10 ข้อเพื่อรับเกียรติบัตรออนไลน์</p>
  </div>

  <div class="ac3-card">
    <h4>เส้นทาง 4 ขั้นตอนสู่การขยายอาชีพอย่างมั่นคง</h4>
    <div class="ac3-steps">
      <div class="ac3-step">
        <span class="ac3-step-num">1</span>
        <div>
          <strong>ฐานเศรษฐกิจพอเพียง &amp; วิเคราะห์ SWOT</strong><br>
          เริ่มต้นด้วยความมีเหตุผล (ข้อมูลจริง) ความพอประมาณ และภูมิคุ้มกันในตัว บนเงื่อนไขความรู้คู่คุณธรรม พร้อมแยกแยะจุดแข็ง–จุดอ่อน (ภายใน) และโอกาส–อุปสรรค (ภายนอก)
        </div>
      </div>
      <div class="ac3-step">
        <span class="ac3-step-num">2</span>
        <div>
          <strong>เขียนแผนธุรกิจครบ 6 องค์ประกอบ</strong><br>
          บทสรุปผู้บริหาร (เขียนหลังสุดแต่วางหน้าแรก), ข้อมูลกิจการและทิศทางกลยุทธ์ (Vision–Mission–Goal–Strategy), SWOT, แผนการตลาด (4Ps), แผนการผลิต/เทคโนโลยี และแผนการเงิน (ต้นทุน–จุดคุ้มทุน–บัญชีธุรกิจ)
        </div>
      </div>
      <div class="ac3-step">
        <span class="ac3-step-num">3</span>
        <div>
          <strong>วิเคราะห์ความเป็นไปได้ &amp; ทำแผนปฏิบัติการ (Action Plan)</strong><br>
          ตรวจความพร้อมก่อนลงทุนและแปลงเป็นตาราง Action Plan ครบ 5 ส่วน: กิจกรรม ระยะเวลา ผู้รับผิดชอบ งบประมาณ และตัวชี้วัดความสำเร็จ (KPI)
        </div>
      </div>
      <div class="ac3-step">
        <span class="ac3-step-num">4</span>
        <div>
          <strong>ขับเคลื่อนและควบคุมตามแผนกลยุทธ์</strong><br>
          ติดตามผลตาม KPI อย่างสม่ำเสมอ จัดทำกฎระเบียบการทำงานที่เป็นมาตรฐาน และปรับกลยุทธ์ทันทีเมื่อสภาพแวดล้อมเปลี่ยนไป
        </div>
      </div>
    </div>
  </div>

  <div class="ac3-callout">
    <strong>พร้อมทำแบบทดสอบหลังเรียน (Post-test) แล้ว!</strong>
    แบบทดสอบหลังเรียนมีจำนวน 10 ข้อ (สลับลำดับคำถามและตัวเลือก) หากได้คะแนนตั้งแต่ <strong>80% ขึ้นไป (8 จาก 10 ข้อ)</strong> ระบบจะออกเกียรติบัตรออนไลน์ให้ดาวน์โหลดได้ทันที กดปุ่มด้านล่างเพื่อเข้าทำแบบทดสอบครับ
  </div>
</div>
HTML;

    return [
        [
            'title' => 'ช่วงที่ 1 · ปฐมนิเทศ นำเข้าสู่บทเรียน และแบบทดสอบก่อนเรียน',
            'description' => 'ทำความเข้าใจโครงสร้างบทเรียนออนไลน์ระดับ ม.ปลาย อช31002 ชมคลิปเปิดประเด็น และประเมินความรู้พื้นฐานก่อนเรียน (15 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'ภาพรวมหลักสูตร ม.ปลาย (อช31002) และจุดประสงค์การเรียนรู้',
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
            'title' => 'ช่วงที่ 2 · เรื่องที่ 1 ระบบการขยายอาชีพตามปรัชญาเศรษฐกิจพอเพียง และ SWOT Analysis',
            'description' => 'ศึกษาหลักเศรษฐกิจพอเพียงกับการขยายอาชีพ การวิเคราะห์ SWOT ระดับ ม.ปลาย พร้อมวิดีโอ ETV ตอนที่ 10 และกิจกรรมวิเคราะห์ออนไลน์ (35 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'ใบความรู้ที่ 1: ระบบการขยายอาชีพตามปรัชญาเศรษฐกิจพอเพียง และ SWOT Analysis',
                    'content_type' => 'html',
                    'content' => $htmlLesson1,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอการสอนหลัก: ทักษะการขยายอาชีพ ม.ปลาย (อช31002) ตอนที่ 10 องค์ประกอบระบบขยายอาชีพ (ETV)',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=Hs0N_6W_FAI',
                    'allow_seek' => 0,
                    'duration' => 1782,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอเสริมความเข้าใจ: SWOT Analysis เครื่องมือการพัฒนากลยุทธ์ (SET Thailand)',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=FkaCW00qMHk',
                    'allow_seek' => 0,
                    'duration' => 358,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'กิจกรรมออนไลน์คั่นเวลา: ฝึกวิเคราะห์ SWOT ธุรกิจเพื่อการขยายอาชีพ',
                    'content_type' => 'html',
                    'content' => $htmlActivitySwot,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
            ],
        ],
        [
            'title' => 'ช่วงที่ 3 · เรื่องที่ 2 โครงสร้างและการจัดทำแผนธุรกิจเพื่อการขยายอาชีพ',
            'description' => 'เจาะลึก 6 องค์ประกอบของแผนธุรกิจ ม.ปลาย (บทสรุปผู้บริหาร ทิศทางกลยุทธ์ แผนการตลาด 4Ps แผนการผลิต และแผนการเงิน) พร้อมวิดีโอ ETV ตอนที่ 11 (35 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'ใบความรู้ที่ 2: องค์ประกอบ 6 ส่วนของแผนธุรกิจเพื่อการขยายอาชีพ',
                    'content_type' => 'html',
                    'content' => $htmlLesson2,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอการสอนหลัก: ทักษะการขยายอาชีพ ม.ปลาย (อช31002) ตอนที่ 11 การจัดทำแผนธุรกิจ (ETV)',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=Ecu8eHW1FdQ',
                    'allow_seek' => 0,
                    'duration' => 1700,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอเสริมสรุปเนื้อหา: การทำแผนธุรกิจเพื่อการขยายอาชีพ รายวิชา อช31002 ม.ปลาย',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=roQFh0Un4C0',
                    'allow_seek' => 0,
                    'duration' => 497,
                ],
            ],
        ],
        [
            'title' => 'ช่วงที่ 4 · เรื่องที่ 3 การวิเคราะห์ความเป็นไปได้ แผนปฏิบัติการ และการขับเคลื่อนธุรกิจ',
            'description' => 'ศึกษาการวิเคราะห์ความเป็นไปได้ ตาราง Action Plan + KPI และขั้นตอนการขับเคลื่อนแผนขยายธุรกิจระดับ ม.ปลาย (15 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'ใบความรู้ที่ 3: การวิเคราะห์ความเป็นไปได้ และแผนปฏิบัติการ (Action Plan & KPI)',
                    'content_type' => 'html',
                    'content' => $htmlLesson3,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอการสอนหลัก: อช31002 ม.ปลาย การวิเคราะห์ความเป็นไปได้ แผนปฏิบัติการในการขยายธุรกิจ (สกร. นครปฐม)',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=MV7bOhQVLlQ',
                    'allow_seek' => 0,
                    'duration' => 181,
                ],
                [
                    'type' => 'lesson',
                    'title' => 'วิดีโอการสอนหลัก: อช31002 ม.ปลาย ขั้นตอนการขับเคลื่อนแผนปฏิบัติการเพื่อการขยายธุรกิจ (สกร. นครปฐม)',
                    'content_type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v=QTiYl76q39c',
                    'allow_seek' => 0,
                    'duration' => 254,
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
            'title' => 'ช่วงที่ 5 · Workshop ออนไลน์: แผนธุรกิจและแผนปฏิบัติการเพื่อการขยายอาชีพ 1 หน้า',
            'description' => 'ลงมือออกแบบแผนธุรกิจฉบับย่อ 1 หน้า (SWOT · 4Ps · เศรษฐกิจพอเพียง · จุดคุ้มทุน · KPI) ผ่านใบงานออนไลน์ (10 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'ใบงานออนไลน์ (ม.ปลาย): แผนธุรกิจและแผนปฏิบัติการเพื่อการขยายอาชีพ 1 หน้า',
                    'content_type' => 'html',
                    'content' => $htmlWorkshop,
                    'allow_seek' => 1,
                    'duration' => null,
                ],
            ],
        ],
        [
            'title' => 'ช่วงที่ 6 · สรุปบทเรียน และแบบทดสอบหลังเรียน (Post-test)',
            'description' => 'ทบทวนสาระสำคัญทั้งบทเรียนระดับ ม.ปลาย ทำแบบทดสอบหลังเรียนผ่านเกณฑ์ 80% และรับเกียรติบัตรออนไลน์ (10 นาที)',
            'items' => [
                [
                    'type' => 'lesson',
                    'title' => 'สรุปสาระสำคัญทั้งบทเรียน (อช31002 ม.ปลาย) และเตรียมสอบหลังเรียน',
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

function ac31002_quiz_questions(): array
{
    return [
        [
            'prompt' => 'ข้อใดให้ความหมายของ "แผนธุรกิจ" (Business Plan) ได้ถูกต้องที่สุด?',
            'choices' => [
                'การกำหนดแนวทางโฆษณาประชาสัมพันธ์ทางการตลาดเพียงอย่างเดียว',
                'เครื่องมือที่ผู้ประกอบการใช้กำหนดขั้นตอนและทิศทางการดำเนินธุรกิจอย่างเป็นระบบ',
                'เอกสารประวัติส่วนตัวของผู้ประกอบการสำหรับใช้ยื่นกู้เงินเท่านั้น',
                'รายงานสรุปยอดขายย้อนหลังประจำปีของกิจการ',
            ],
            'correct' => ['เครื่องมือที่ผู้ประกอบการใช้กำหนดขั้นตอนและทิศทางการดำเนินธุรกิจอย่างเป็นระบบ'],
            'explanation' => 'แผนธุรกิจคือเครื่องมือที่ผู้ประกอบการใช้กำหนดทิศทาง กลยุทธ์ และขั้นตอนการดำเนินงานทั้งด้านการตลาด การผลิต การจัดการ และการเงินอย่างเป็นระบบ',
        ],
        [
            'prompt' => 'เหตุผลสำคัญที่ทำให้ผู้ประกอบการต้องทบทวนและ "ขยายอาชีพ" คือข้อใด?',
            'choices' => [
                'สภาพแวดล้อมทางเศรษฐกิจ สังคม และเทคโนโลยีที่เปลี่ยนแปลงไป',
                'ต้องการชื่อเสียงโด่งดังในสังคมออนไลน์เท่านั้น',
                'ความเบื่อหน่ายในการทำงานรูปแบบเดิมโดยไม่มีข้อมูลรองรับ',
                'ต้องการเลียนแบบคู่แข่งรายใหญ่ทุกประการ',
            ],
            'correct' => ['สภาพแวดล้อมทางเศรษฐกิจ สังคม และเทคโนโลยีที่เปลี่ยนแปลงไป'],
            'explanation' => 'การเปลี่ยนแปลงทางเศรษฐกิจ สังคม พฤติกรรมผู้บริโภค และเทคโนโลยีทำให้ผู้ประกอบการต้องพัฒนาและขยายอาชีพให้ทันสมัยและมั่นคงอยู่เสมอ',
        ],
        [
            'prompt' => 'การเริ่มต้นจัดทำแผนธุรกิจตามแนวปรัชญาของเศรษฐกิจพอเพียง ควรเริ่มจากหลักการใดเป็นอันดับแรก?',
            'choices' => [
                'การกู้ยืมเงินทุนจำนวนมากเพื่อเปิดสาขาให้เร็วที่สุด',
                'ใช้ความมีเหตุผลในการศึกษาข้อมูลสารสนเทศและความต้องการของตลาดอย่างรอบด้าน',
                'การตั้งเป้าหมายผลกำไรสูงสุดโดยไม่คำนึงถึงต้นทุนและคุณภาพ',
                'การลดราคาสินค้าให้ต่ำกว่าต้นทุนเพื่อแย่งลูกค้า',
            ],
            'correct' => ['ใช้ความมีเหตุผลในการศึกษาข้อมูลสารสนเทศและความต้องการของตลาดอย่างรอบด้าน'],
            'explanation' => 'การจัดทำแผนธุรกิจตามแนวเศรษฐกิจพอเพียงเริ่มต้นด้วยความมีเหตุผล ศึกษาข้อมูลจริงและความต้องการของตลาดให้ชัดเจนว่าทำอะไร เพื่อใคร และเพราะเหตุใด',
        ],
        [
            'prompt' => 'การสร้าง "ภูมิคุ้มกันที่ดีในตัว" ตามหลักเศรษฐกิจพอเพียง นำมาประยุกต์ใช้ในการขยายอาชีพได้อย่างไร?',
            'choices' => [
                'กู้ยืมเงินนอกระบบมาลงทุนเพิ่มเพื่อขยายกิจการอย่างรวดเร็ว',
                'ผลิตสินค้าในปริมาณมากที่สุดโดยไม่ต้องสำรวจความต้องการของลูกค้า',
                'กำหนดเป้าหมายให้สอดคล้องกับศักยภาพของกิจการ วางแผนรับมือความเสี่ยง และไม่ลงทุนเกินตัว',
                'ลดคุณภาพวัตถุดิบลงเพื่อให้ได้กำไรต่อชิ้นสูงขึ้น',
            ],
            'correct' => ['กำหนดเป้าหมายให้สอดคล้องกับศักยภาพของกิจการ วางแผนรับมือความเสี่ยง และไม่ลงทุนเกินตัว'],
            'explanation' => 'การมีภูมิคุ้มกันที่ดีคือการประเมินจุดแข็ง–จุดอ่อนของกิจการ วางแผนสำรองรับมือความเปลี่ยนแปลง และลงทุนอย่างพอประมาณไม่เกินกำลัง',
        ],
        [
            'prompt' => 'ในการวิเคราะห์ SWOT ของธุรกิจ ข้อใดจัดเป็น "ปัจจัยภายในกิจการ" ที่ผู้ประกอบการควบคุมหรือปรับปรุงได้?',
            'choices' => [
                'โอกาส (Opportunities) และอุปสรรค (Threats)',
                'จุดแข็ง (Strengths) และจุดอ่อน (Weaknesses)',
                'นโยบายเศรษฐกิจและการเมืองระดับประเทศ',
                'สภาพอากาศและภัยธรรมชาติ',
            ],
            'correct' => ['จุดแข็ง (Strengths) และจุดอ่อน (Weaknesses)'],
            'explanation' => 'จุดแข็ง (S) และจุดอ่อน (W) เป็นปัจจัยภายในกิจการที่ผู้ประกอบการควบคุมและปรับปรุงได้ ส่วนโอกาส (O) และอุปสรรค (T) เป็นปัจจัยภายนอก',
        ],
        [
            'prompt' => 'ส่วนใดของแผนธุรกิจที่มักเขียนเป็นลำดับสุดท้าย แต่นำมาวางไว้หน้าแรกสุดเพื่อให้ผู้อ่านหรือแหล่งทุนเห็นภาพรวมทันที?',
            'choices' => [
                'แผนการผลิตและบริการ',
                'แผนการตลาด',
                'บทสรุปผู้บริหาร (Executive Summary)',
                'ภาคผนวกและเอกสารอ้างอิง',
            ],
            'correct' => ['บทสรุปผู้บริหาร (Executive Summary)'],
            'explanation' => 'บทสรุปผู้บริหาร (Executive Summary) ต้องสรุปสาระสำคัญจากทุกส่วนของแผนธุรกิจ จึงมักเขียนหลังสุด แต่นำมาวางไว้หน้าแรกสุดของเล่ม',
        ],
        [
            'prompt' => 'การกำหนดกลุ่มลูกค้าเป้าหมาย ช่องทางการจัดจำหน่าย การตั้งราคา และการส่งเสริมการขาย (4Ps) อยู่ในส่วนใดของแผนธุรกิจ?',
            'choices' => [
                'แผนการตลาด (Marketing Plan)',
                'แผนการผลิต (Production Plan)',
                'แผนการจัดการบุคลากร (Organization Plan)',
                'แผนการเงิน (Financial Plan)',
            ],
            'correct' => ['แผนการตลาด (Marketing Plan)'],
            'explanation' => 'แผนการตลาดครอบคลุมการวิเคราะห์กลุ่มเป้าหมาย คู่แข่ง และกลยุทธ์ส่วนประสมการตลาด 4Ps (Product, Price, Place, Promotion)',
        ],
        [
            'prompt' => 'ข้อใดกล่าวถึง "เป้าหมาย" (Goal) ในแผนธุรกิจเพื่อการขยายอาชีพได้ถูกต้องที่สุด?',
            'choices' => [
                'ภาพฝันในอนาคตที่กว้างๆ และไม่สามารถวัดผลได้',
                'ผลสำเร็จที่กำหนดชัดเจนในเชิงปริมาณ มีกรอบเวลา และสามารถวัดผลได้จริง',
                'รายการอุปสรรคจากคู่แข่งและภาวะเศรษฐกิจภายนอก',
                'กฎระเบียบการลาหยุดของพนักงานในกิจการ',
            ],
            'correct' => ['ผลสำเร็จที่กำหนดชัดเจนในเชิงปริมาณ มีกรอบเวลา และสามารถวัดผลได้จริง'],
            'explanation' => 'เป้าหมาย (Goal) ต้องกำหนดผลสำเร็จในเชิงปริมาณพร้อมกรอบเวลาที่ติดตามและวัดผลได้จริง เช่น ยอดขายต่อเดือนหรือจำนวนลูกค้าใหม่',
        ],
        [
            'prompt' => 'การวิเคราะห์ "แผนการเงิน" ก่อนขยายธุรกิจ ควรให้ความสำคัญกับเรื่องใดมากที่สุด?',
            'choices' => [
                'การประมาณการต้นทุน รายรับ–รายจ่าย จุดคุ้มทุน และการจัดทำบัญชีธุรกิจอย่างเป็นระบบ',
                'การเลือกสีโลโก้และชื่อร้านให้สะดุดตาเพียงอย่างเดียว',
                'การนำเงินส่วนตัวและเงินร้านปะปนกันเพื่อความสะดวกในการใช้จ่าย',
                'การดูยอดขายของกิจการอื่นโดยไม่ต้องคำนวณต้นทุนของตนเอง',
            ],
            'correct' => ['การประมาณการต้นทุน รายรับ–รายจ่าย จุดคุ้มทุน และการจัดทำบัญชีธุรกิจอย่างเป็นระบบ'],
            'explanation' => 'แผนการเงินที่ดีต้องประมาณการเงินลงทุน ต้นทุน รายรับ–รายจ่าย จุดคุ้มทุน และจัดทำบัญชีแยกออกจากเงินส่วนตัวเพื่อควบคุมสภาพคล่องได้แม่นยำ',
        ],
        [
            'prompt' => 'ตาราง "แผนปฏิบัติการ" (Action Plan) เพื่อขับเคลื่อนการขยายธุรกิจ ควรประกอบด้วยองค์ประกอบสำคัญใดบ้าง?',
            'choices' => [
                'กิจกรรม ระยะเวลา ผู้รับผิดชอบ งบประมาณ และตัวชี้วัดความสำเร็จ (KPI)',
                'เฉพาะชื่อสินค้าและหมายเลขโทรศัพท์ของร้าน',
                'เฉพาะรายชื่อคู่แข่งในจังหวัดใกล้เคียง',
                'ไม่ต้องกำหนดระยะเวลาและผู้รับผิดชอบ ให้ทำตามความสะดวก',
            ],
            'correct' => ['กิจกรรม ระยะเวลา ผู้รับผิดชอบ งบประมาณ และตัวชี้วัดความสำเร็จ (KPI)'],
            'explanation' => 'ตาราง Action Plan ที่สมบูรณ์ต้องระบุกิจกรรม/ขั้นตอน ระยะเวลาดำเนินการ ผู้รับผิดชอบ งบประมาณ/ทรัพยากร และตัวชี้วัดความสำเร็จ (KPI) เพื่อควบคุมติดตามได้จริง',
        ],
    ];
}

function ac31002_resolve_certificate_template(PDO $pdo, ?int $preferredCourseId = null): ?array
{
    $root = dirname(__DIR__);
    if ($preferredCourseId !== null && $preferredCourseId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM certificate_settings WHERE course_id = ? LIMIT 1');
        $stmt->execute([$preferredCourseId]);
        $own = $stmt->fetch();
        if ($own) {
            $bg = ltrim((string) ($own['background_image'] ?? ''), '/');
            if ($bg !== '' && is_file($root . '/' . $bg)) {
                return $own;
            }
        }
    }

    $rows = $pdo->query(
        'SELECT * FROM certificate_settings
         WHERE background_image IS NOT NULL AND background_image <> ""
         ORDER BY updated_at DESC, id DESC
         LIMIT 10'
    )->fetchAll();

    foreach ($rows as $row) {
        $bg = ltrim((string) ($row['background_image'] ?? ''), '/');
        if ($bg !== '' && is_file($root . '/' . $bg)) {
            return $row;
        }
    }

    return null;
}

function refresh_ac31002_html_lessons(PDO $pdo, int $courseId): void
{
    $update = $pdo->prepare(
        "UPDATE lessons
         SET content = ?, updated_at = NOW()
         WHERE course_id = ? AND content_type = 'html' AND title = ?"
    );
    foreach (ac31002_curriculum_blueprint() as $section) {
        foreach ($section['items'] as $item) {
            if (($item['type'] ?? '') === 'lesson' && ($item['content_type'] ?? '') === 'html') {
                $update->execute([$item['content'], $courseId, $item['title']]);
            }
        }
    }
}

function seed_or_upgrade_ac31002_course(PDO $pdo): int
{
    $hsStmt = $pdo->prepare('SELECT id FROM courses WHERE title = ? LIMIT 1');
    $hsStmt->execute([AC31002_COURSE_TITLE]);
    $existingHsId = (int) $hsStmt->fetchColumn();
    if ($existingHsId > 0) {
        // Safely refresh mobile-responsive HTML lessons in place without disturbing learner progress.
        refresh_ac31002_html_lessons($pdo, $existingHsId);
        return $existingHsId;
    }

    $legacyStmt = $pdo->prepare('SELECT id FROM courses WHERE title = ? LIMIT 1');
    $legacyStmt->execute([AC31002_LEGACY_PRIMARY_TITLE]);
    $legacyCourseId = (int) $legacyStmt->fetchColumn();

    $description = 'หลักสูตรออนไลน์ 100% รายวิชาทักษะการขยายอาชีพ (อช31002) ระดับมัธยมศึกษาตอนปลาย (เวลาเรียนประมาณ 2 ชั่วโมง) ครอบคลุมองค์ประกอบระบบการขยายอาชีพตามหลักปรัชญาของเศรษฐกิจพอเพียง การวิเคราะห์สภาพแวดล้อมทางธุรกิจด้วย SWOT การจัดทำแผนธุรกิจ 6 องค์ประกอบหลัก (บทสรุปผู้บริหาร วิสัยทัศน์–กลยุทธ์ แผนการตลาด 4Ps แผนการผลิต และแผนการเงิน/จุดคุ้มทุน) การวิเคราะห์ความเป็นไปได้และการขับเคลื่อนแผนปฏิบัติการ (Action Plan & KPI) พร้อมใบงานออนไลน์ออกแบบแผนธุรกิจเพื่อการขยายอาชีพฉบับย่อ 1 หน้า แบบทดสอบก่อน–หลังเรียน และเกียรติบัตรเมื่อผ่านเกณฑ์ (หมายเหตุ: วิดีโอทุกตอนระบบล็อกห้ามกดข้ามหรือกรอไปข้างหน้า)';
    $coverUrl = is_file(dirname(__DIR__) . '/' . AC31002_COVER_PATH) ? AC31002_COVER_PATH : '';
    $sectionsBlueprint = ac31002_curriculum_blueprint();
    $quizQuestions = ac31002_quiz_questions();

    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }

    try {
        if ($legacyCourseId > 0) {
            $courseId = $legacyCourseId;
            $pdo->prepare(
                'UPDATE courses
                 SET title = ?, description = ?, category = ?, cover_url = ?, pass_percent = ?, allow_retake = ?,
                     shuffle_pre_choices = ?, shuffle_post_choices = ?, certificate_title = ?, access_mode = ?, is_published = ?,
                     updated_at = NOW()
                 WHERE id = ?'
            )->execute([
                AC31002_COURSE_TITLE,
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
                $courseId,
            ]);

            $pdo->prepare('DELETE FROM curriculum_items WHERE course_id = ?')->execute([$courseId]);
            $pdo->prepare('DELETE FROM curriculum_sections WHERE course_id = ?')->execute([$courseId]);
            $pdo->prepare('DELETE FROM lessons WHERE course_id = ?')->execute([$courseId]);
            $pdo->prepare('DELETE FROM quiz_sets WHERE course_id = ?')->execute([$courseId]);
            $pdo->prepare('DELETE FROM questions WHERE course_id = ?')->execute([$courseId]);
        } else {
            $pdo->prepare(
                'INSERT INTO courses (title, description, category, cover_url, pass_percent, allow_retake, shuffle_pre_choices, shuffle_post_choices, certificate_title, access_mode, is_published)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                AC31002_COURSE_TITLE,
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
        }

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
            'แบบทดสอบก่อนเรียน (Pre-test): การจัดทำแผนธุรกิจเพื่อการขยายอาชีพ (อช31002)',
            'ประเมินความรู้พื้นฐานระดับ ม.ปลาย ก่อนเริ่มเรียน จำนวน 10 ข้อ (ไม่นำมาคิดเกณฑ์เกียรติบัตร)',
            0,
            1,
        ]);
        $quizSetIds['pre'] = (int) $pdo->lastInsertId();

        $insertSet->execute([
            $courseId,
            'แบบทดสอบหลังเรียน (Post-test): การจัดทำแผนธุรกิจเพื่อการขยายอาชีพ (อช31002)',
            'วัดผลสัมฤทธิ์ระดับ ม.ปลาย จำนวน 10 ข้อ สลับลำดับข้อและตัวเลือก เกณฑ์ผ่าน 80% ขึ้นไป (8 จาก 10 ข้อ) เพื่อรับเกียรติบัตรออนไลน์',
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

        $tpl = ac31002_resolve_certificate_template($pdo, $courseId);
        $certBody = "เพื่อแสดงว่าได้ผ่านการเรียนรู้ในหลักสูตร\n" . AC31002_COURSE_TITLE . "\nโดยผ่านแบบทดสอบหลังเรียนตามเกณฑ์ที่กำหนด";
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
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                background_image = VALUES(background_image),
                logo_image = VALUES(logo_image),
                signature_image = VALUES(signature_image),
                issuer_name = VALUES(issuer_name),
                signature_name = VALUES(signature_name),
                title_text = VALUES(title_text),
                body_text = VALUES(body_text),
                positions = VALUES(positions),
                updated_at = NOW()'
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
