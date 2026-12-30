(() => {
    const STRENGTH_KEY = 'sena_ac31002_hs_strength';
    const PLAN_KEY = 'sena_ac31002_hs_plan_v1';

    function initSwotActivity(): void {
        const root = document.getElementById('ac3-swot-activity');
        if (!root) {
            return;
        }

        const explanations: Record<string, string> = {
            '0': 'ถูกต้อง! มาตรฐานการผลิต อย. และฐานลูกค้าประจำเป็นความเข้มแข็งภายในของกิจการเอง จึงเป็นจุดแข็ง (Strengths)',
            '1': 'ถูกต้อง! การบริหารบัญชีและกำลังการผลิตที่ยังไม่เพียงพอเป็นข้อจำกัดภายในกิจการที่ปรับปรุงได้ จึงเป็นจุดอ่อน (Weaknesses)',
            '2': 'ถูกต้อง! ระบบอีคอมเมิร์ซและขนส่งเป็นสภาพแวดล้อมภายนอกที่เอื้อให้ขยายตลาดได้ จึงเป็นโอกาส (Opportunities)',
            '3': 'ถูกต้อง! การแข่งขันด้านราคาจากคู่แข่งและต้นทุนตลาดที่สูงขึ้นเป็นปัจจัยภายนอกด้านลบ จึงเป็นอุปสรรค (Threats)',
        };

        root.querySelectorAll<HTMLElement>('[data-swot-quiz] [data-q]').forEach((box) => {
            const q = box.getAttribute('data-q') ?? '';
            const ans = box.getAttribute('data-ans') ?? '';
            const fb = box.querySelector<HTMLElement>('[data-fb]');
            const chips = box.querySelectorAll<HTMLButtonElement>('[data-choice]');
            chips.forEach((btn) => {
                btn.addEventListener('click', () => {
                    chips.forEach((b) => {
                        b.classList.remove('is-active');
                        b.setAttribute('aria-pressed', 'false');
                    });
                    btn.classList.add('is-active');
                    btn.setAttribute('aria-pressed', 'true');
                    const picked = btn.getAttribute('data-choice') ?? '';
                    if (fb) {
                        fb.hidden = false;
                        if (picked === ans) {
                            fb.className = 'ac3-feedback is-ok';
                            fb.textContent = explanations[q] ?? 'ถูกต้องครับ!';
                        } else {
                            fb.className = 'ac3-feedback is-err';
                            fb.textContent = 'ยังไม่ใช่ครับ ลองพิจารณาว่าเป็นปัจจัยภายใน (ควบคุมเองได้) หรือภายนอก และส่งผลบวกหรือลบต่อกิจการ';
                        }
                    }
                });
            });
        });

        const input = document.getElementById('ac3-biz-strength') as HTMLTextAreaElement | null;
        const saveBtn = document.getElementById('ac3-save-strength') as HTMLButtonElement | null;
        const status = document.getElementById('ac3-strength-status') as HTMLElement | null;

        try {
            const saved = window.localStorage.getItem(STRENGTH_KEY);
            if (saved && input) {
                input.value = saved;
            }
        } catch {
            // ignore storage failure
        }

        root.querySelectorAll<HTMLButtonElement>('[data-preset]').forEach((chip) => {
            chip.addEventListener('click', () => {
                if (!input) {
                    return;
                }
                input.value = chip.getAttribute('data-preset') ?? '';
                input.focus();
            });
        });

        saveBtn?.addEventListener('click', () => {
            const val = (input?.value ?? '').trim();
            if (!status) {
                return;
            }
            if (!val) {
                status.hidden = false;
                status.className = 'ac3-feedback is-err';
                status.textContent = 'กรุณาพิมพ์หรือเลือกจุดแข็งของธุรกิจอย่างน้อย 1 ข้อก่อนบันทึกครับ';
                return;
            }
            try {
                window.localStorage.setItem(STRENGTH_KEY, val);
            } catch {
                // ignore storage failure
            }
            status.hidden = false;
            status.className = 'ac3-feedback is-ok';
            status.textContent = 'บันทึกเรียบร้อยแล้ว! ระบบจะเชื่อมต่อไปยังใบงานแผนธุรกิจช่วงที่ 5 อัตโนมัติ กดปุ่มด้านล่างเพื่อเข้าสู่เรื่องที่ 2 ได้เลยครับ';
        });
    }

    function initWorkshop(): void {
        const root = document.getElementById('ac3-workshop');
        if (!root) {
            return;
        }

        const fields = [
            'career', 's', 'w', 'o', 't',
            'vision', 'goal', 'marketing', 'sep',
            'finance', 'owner', 'timeline', 'kpi',
        ] as const;
        type FieldKey = (typeof fields)[number];

        const getFieldEl = (key: FieldKey): HTMLInputElement | HTMLTextAreaElement | null =>
            document.getElementById(`wp3-${key}`) as HTMLInputElement | HTMLTextAreaElement | null;

        const readState = (): Record<FieldKey, string> => {
            const data = {} as Record<FieldKey, string>;
            fields.forEach((f) => {
                data[f] = (getFieldEl(f)?.value ?? '').trim();
            });
            return data;
        };

        const updateMeter = (): void => {
            const data = readState();
            const filled = fields.filter((f) => data[f].length > 0).length;
            const pct = Math.round((filled / fields.length) * 100);
            const bar = document.getElementById('ac3-meter-fill');
            const lbl = document.getElementById('ac3-progress-label');
            if (bar) {
                bar.style.width = `${pct}%`;
            }
            if (lbl) {
                lbl.textContent = `${pct}% (${filled}/${fields.length} ช่อง)`;
            }
            try {
                window.localStorage.setItem(PLAN_KEY, JSON.stringify(data));
            } catch {
                // ignore storage failure
            }
        };

        const renderPreview = (): void => {
            const data = readState();
            fields.forEach((f) => {
                const target = document.getElementById(`pv3-${f}`);
                if (target) {
                    target.textContent = data[f] || '— (ยังไม่ได้กรอก)';
                }
            });
            const preview = document.getElementById('wp3-preview');
            if (preview) {
                preview.hidden = false;
                preview.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
            const status = document.getElementById('wp3-status');
            if (status) {
                status.hidden = false;
                status.className = 'ac3-feedback is-ok';
                status.textContent = 'สร้างการ์ดสรุปแผนธุรกิจเพื่อการขยายอาชีพ 1 หน้าเรียบร้อยแล้ว! เมื่อตรวจสอบครบถ้วน กดปุ่ม "เรียนจบแล้ว ไปขั้นต่อไป" ด้านล่างเพื่อเข้าสู่ช่วงสรุปและแบบทดสอบหลังเรียนได้เลยครับ';
            }
        };

        try {
            const savedRaw = window.localStorage.getItem(PLAN_KEY);
            if (savedRaw) {
                const parsed = JSON.parse(savedRaw) as Record<string, unknown>;
                fields.forEach((f) => {
                    const input = getFieldEl(f);
                    if (parsed && typeof parsed[f] === 'string' && input) {
                        input.value = parsed[f] as string;
                    }
                });
            }
            const savedStrength = window.localStorage.getItem(STRENGTH_KEY);
            const strengthInput = getFieldEl('s');
            if (savedStrength && strengthInput && !strengthInput.value.trim()) {
                strengthInput.value = savedStrength;
            }
        } catch {
            // ignore storage failure
        }

        fields.forEach((f) => {
            getFieldEl(f)?.addEventListener('input', updateMeter);
        });

        root.querySelectorAll<HTMLButtonElement>('[data-career]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const input = getFieldEl('career');
                if (input) {
                    input.value = btn.getAttribute('data-career') ?? '';
                    updateMeter();
                }
            });
        });

        document.getElementById('wp3-fill-example')?.addEventListener('click', () => {
            const sample: Record<FieldKey, string> = {
                career: 'แบรนด์กล้วยอบน้ำผึ้งและผลไม้อบแห้งชุมชนจำหน่ายออนไลน์',
                s: 'มีวัตถุดิบกล้วยน้ำว้าปลอดสารจากเครือข่ายเกษตรกรในอำเภอ ต้นทุนแข่งขันได้ และควบคุมความสะอาดทุกขั้นตอน',
                w: 'บรรจุภัณฑ์เดิมเก็บได้สั้น และยังไม่มีระบบบัญชีต้นทุนและช่องทางขายออนไลน์อย่างเป็นทางการ',
                o: 'กระแสขนมเพื่อสุขภาพเติบโตสูง แพลตฟอร์ม TikTok Shop / Shopee และขนส่งเอกชนเข้าถึงลูกค้าได้ทั่วประเทศ',
                t: 'มีสินค้าใกล้เคียงแข่งขันด้านราคา และราคาน้ำผึ้งกับบรรจุภัณฑ์มีแนวโน้มปรับตัวสูงขึ้น',
                vision: 'ยกระดับแบรนด์ขนมแปรรูปเพื่อสุขภาพประจำอำเภอให้มีมาตรฐานและจำหน่ายทั่วประเทศภายใน 3 ปี',
                goal: 'สร้างยอดขายออนไลน์ไม่น้อยกว่า 35,000 บาท/เดือน และมีกำไรสุทธิเฉลี่ย 25% ภายใน 6 เดือน',
                marketing: 'สินค้าซองซิปล็อก 100 กรัม ราคา 59 บาท ขายผ่านเพจ/LINE OA/TikTok Shop พร้อมโปรชุดทดลองและส่งฟรีเมื่อซื้อครบ 3 ซอง',
                sep: 'ขยายกำลังผลิตแบบพอประมาณตามยอดสั่งซื้อ ใช้เงินทุนสะสมไม่ก่อหนี้เกินตัว และกันเงินสำรองหมุนเวียน 20% เป็นภูมิคุ้มกัน',
                finance: 'ลงทุนเครื่องอบและบรรจุภัณฑ์ 12,000 บาท ต้นทุนเฉลี่ย 32 บาท/ซอง จุดคุ้มทุนประมาณ 445 ซอง (คืนทุนใน 2–3 เดือน)',
                owner: 'เจ้าของกิจการดูแลบัญชีและการตลาด 1 คน + สมาชิกกลุ่มผลิต 2 คน ใช้เครื่องอบลมร้อนควบคุมอุณหภูมิ',
                timeline: 'เดือนที่ 1 พัฒนาบรรจุภัณฑ์และคำนวณต้นทุน · เดือนที่ 2 เปิดร้านออนไลน์และทำรีวิว · เดือนที่ 3 ขยายจุดฝากขาย',
                kpi: 'ยอดขายเดือนละ 600 ซองขึ้นไป อัตราลูกค้าซื้อซ้ำอย่างน้อย 35% และปิดบัญชีรายรับ–รายจ่ายครบทุกสิ้นเดือน',
            };
            fields.forEach((f) => {
                const input = getFieldEl(f);
                if (input) {
                    input.value = sample[f];
                }
            });
            updateMeter();
            renderPreview();
        });

        document.getElementById('wp3-clear')?.addEventListener('click', () => {
            fields.forEach((f) => {
                const input = getFieldEl(f);
                if (input) {
                    input.value = '';
                }
            });
            try {
                window.localStorage.removeItem(PLAN_KEY);
            } catch {
                // ignore
            }
            const preview = document.getElementById('wp3-preview');
            if (preview) {
                preview.hidden = true;
            }
            const status = document.getElementById('wp3-status');
            if (status) {
                status.hidden = true;
            }
            updateMeter();
        });

        document.getElementById('wp3-generate')?.addEventListener('click', () => {
            updateMeter();
            renderPreview();
        });

        document.getElementById('wp3-copy')?.addEventListener('click', async () => {
            const d = readState();
            const lines = [
                '=== แผนธุรกิจและแผนปฏิบัติการเพื่อการขยายอาชีพ 1 หน้า (อช31002 ม.ปลาย) ===',
                'กิจการ/โครงการ: ' + (d.career || '-'),
                '',
                '[1. การวิเคราะห์ SWOT]',
                '- จุดแข็ง (S): ' + (d.s || '-'),
                '- จุดอ่อน (W): ' + (d.w || '-'),
                '- โอกาส (O): ' + (d.o || '-'),
                '- อุปสรรค (T): ' + (d.t || '-'),
                '',
                '[2. ทิศทางกลยุทธ์และการตลาด]',
                '- วิสัยทัศน์ (Vision): ' + (d.vision || '-'),
                '- เป้าหมาย (Goal): ' + (d.goal || '-'),
                '- แผนการตลาด (4Ps): ' + (d.marketing || '-'),
                '- หลักเศรษฐกิจพอเพียง: ' + (d.sep || '-'),
                '',
                '[3. แผนปฏิบัติการ (Action Plan) และ KPI]',
                '- งบประมาณและจุดคุ้มทุน: ' + (d.finance || '-'),
                '- ผู้รับผิดชอบและทรัพยากร: ' + (d.owner || '-'),
                '- ระยะเวลา (Timeline): ' + (d.timeline || '-'),
                '- ตัวชี้วัดความสำเร็จ (KPI): ' + (d.kpi || '-'),
            ].join('\n');
            const status = document.getElementById('wp3-status');
            try {
                await navigator.clipboard.writeText(lines);
                if (status) {
                    status.hidden = false;
                    status.className = 'ac3-feedback is-ok';
                    status.textContent = 'คัดลอกข้อความแผนธุรกิจ 1 หน้าลงคลิปบอร์ดแล้วครับ';
                }
            } catch {
                if (status) {
                    status.hidden = false;
                    status.className = 'ac3-feedback is-err';
                    status.textContent = 'เบราว์เซอร์ไม่อนุญาตให้คัดลอกอัตโนมัติ สามารถกดปุ่ม "พิมพ์ / บันทึกเป็น PDF" แทนได้ครับ';
                }
            }
        });

        document.getElementById('wp3-print')?.addEventListener('click', () => {
            const d = readState();
            const esc = (s: string): string =>
                String(s || '—').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c] ?? c));
            const win = window.open('', '_blank', 'width=900,height=720');
            if (!win) {
                window.print();
                return;
            }
            win.document.write(
                `<!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>แผนธุรกิจเพื่อการขยายอาชีพ 1 หน้า (อช31002 ม.ปลาย)</title><style>*{box-sizing:border-box}body{font-family:Anuphan,Sarabun,sans-serif;padding:24px;color:#0f172a;line-height:1.65;margin:0}h1{color:#06344b;margin:0 0 6px;font-size:20px;line-height:1.4}.sub{color:#475569;margin-bottom:16px;font-size:14px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px}.box{border:1px solid #cbd5e1;border-radius:10px;padding:12px;overflow-wrap:break-word}.box b{display:block;color:#0f766e;margin-bottom:4px}@media (max-width:600px){body{padding:14px}.grid{grid-template-columns:1fr}}</style></head><body><h1>แผนธุรกิจเพื่อการขยายอาชีพ 1 หน้า: ${esc(d.career)}</h1><div class="sub">รายวิชา ทักษะการขยายอาชีพ (อช31002) ระดับมัธยมศึกษาตอนปลาย</div><div class="grid"><div class="box"><b>S — จุดแข็ง</b>${esc(d.s)}</div><div class="box"><b>W — จุดอ่อน</b>${esc(d.w)}</div><div class="box"><b>O — โอกาส</b>${esc(d.o)}</div><div class="box"><b>T — อุปสรรค</b>${esc(d.t)}</div></div><div class="grid"><div class="box"><b>วิสัยทัศน์ (Vision)</b>${esc(d.vision)}</div><div class="box"><b>เป้าหมาย (Goal)</b>${esc(d.goal)}</div><div class="box"><b>แผนการตลาด (4Ps)</b>${esc(d.marketing)}</div><div class="box"><b>หลักเศรษฐกิจพอเพียง</b>${esc(d.sep)}</div></div><div class="grid"><div class="box"><b>1. งบประมาณและจุดคุ้มทุน</b>${esc(d.finance)}</div><div class="box"><b>2. ผู้รับผิดชอบและทรัพยากร</b>${esc(d.owner)}</div><div class="box"><b>3. ระยะเวลา (Timeline)</b>${esc(d.timeline)}</div><div class="box"><b>4. ตัวชี้วัดความสำเร็จ (KPI)</b>${esc(d.kpi)}</div></div></body></html>`
            );
            win.document.close();
            win.focus();
            win.print();
        });

        updateMeter();
    }

    initSwotActivity();
    initWorkshop();
})();
