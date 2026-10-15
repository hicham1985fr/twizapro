/*
 * TWIZA — builds the partner space user guide as Word files, from fr.md and
 * ar.md beside this script (owner, 2026-10-15).
 *
 *   NODE_PATH=<dir with node_modules/docx> node build-guide.js <out dir>
 *
 * Writes Guide-Espace-partenaire-TWIZA-FR.docx and دليل-فضاء-الشريك-تويزا-AR.docx.
 * The Markdown is a small, known subset: # ## ### headings, paragraphs,
 * « - » bullets (two levels), « 1. » steps, | tables |, ![caption](img),
 * > notes, *italic* and **bold**. Arabic is written right to left throughout.
 */
'use strict';
const fs = require('fs');
const path = require('path');
const {
  Document, Packer, Paragraph, TextRun, HeadingLevel, AlignmentType, ImageRun, Table, TableRow, TableCell,
  WidthType, ShadingType, BorderStyle, LevelFormat, TableOfContents, Footer, Header, PageNumber, PageBreak,
} = require('docx');

const HERE = __dirname;
const OUT = process.argv[2] || HERE;
const TEXT_WIDTH = 9638; // A4, 2 cm margins, in DXA
const INK = '2B2620', ACCENT = 'A8560A', MUTED = '6B6157', LINE = 'E6DDD2', TINT = 'FAF6F0';

const LANG = {
  fr: {
    file: 'Guide-Espace-partenaire-TWIZA-FR.docx', rtl: false, font: 'Calibri',
    title: 'Guide de l’Espace partenaire', subtitle: 'Pour tous les partenaires de TWIZA',
    date: 'Version du 15 octobre 2026', toc: 'Sommaire', page: 'Page', of: 'sur',
    header: 'TWIZA — Guide de l’Espace partenaire',
    tocNote: 'Si le sommaire est vide, faites un clic droit dessus puis « Mettre à jour les champs ».',
  },
  ar: {
    file: 'دليل-فضاء-الشريك-تويزا-AR.docx', rtl: true, font: 'Arial',
    title: 'دليل فضاء الشريك', subtitle: 'لكل شركاء تويزا',
    date: 'نسخة 15 أكتوبر 2026', toc: 'الفهرس', page: 'الصفحة', of: 'من',
    header: 'تويزا — دليل فضاء الشريك',
    tocNote: 'إن ظهر الفهرس فارغًا، انقروا عليه بالزر الأيمن ثم « تحديث الحقل ».',
  },
};

/* ── inline text: **bold**, *italic*, the rest as is ── */
function runs(text, L, base = {}) {
  const out = [];
  const re = /(\*\*[^*]+\*\*|\*[^*]+\*)/g;
  let last = 0, m;
  const push = (t, extra = {}) => { if (t) out.push(new TextRun({ text: t, rightToLeft: L.rtl, font: { ascii: L.font, hAnsi: L.font, cs: 'Arial' }, ...base, ...extra })); };
  while ((m = re.exec(text))) {
    push(text.slice(last, m.index));
    if (m[0].startsWith('**')) push(m[0].slice(2, -2), { bold: true });
    else push(m[0].slice(1, -1), { italics: true });
    last = m.index + m[0].length;
  }
  push(text.slice(last));
  return out;
}

function pngSize(buf) {
  if (buf[0] === 0x89) return [buf.readUInt32BE(16), buf.readUInt32BE(20)];
  // JPEG: walk the markers to the first SOFn
  let i = 2;
  while (i < buf.length) {
    if (buf[i] !== 0xff) { i++; continue; }
    const marker = buf[i + 1], len = buf.readUInt16BE(i + 2);
    if (marker >= 0xc0 && marker <= 0xc3) return [buf.readUInt16BE(i + 7), buf.readUInt16BE(i + 5)];
    i += 2 + len;
  }
  return [600, 400];
}

function image(rel, caption, L, maxW = 600, maxH = 760) {
  const file = path.join(HERE, rel);
  const data = fs.readFileSync(file);
  let [w, h] = pngSize(data);
  const k = Math.min(maxW / w, maxH / h, 1);
  const type = rel.endsWith('.jpg') ? 'jpg' : 'png';
  const out = [new Paragraph({
    alignment: AlignmentType.CENTER, spacing: { before: 120, after: 60 }, keepNext: true,
    children: [new ImageRun({ type, data, transformation: { width: Math.round(w * k), height: Math.round(h * k) },
      altText: { title: caption, description: caption, name: path.basename(rel) } })],
  })];
  if (caption) out.push(new Paragraph({ alignment: AlignmentType.CENTER, bidirectional: L.rtl, spacing: { after: 200 },
    children: runs(caption, L, { italics: true, size: 18, color: MUTED }) }));
  return out;
}

function table(rows, L) {
  const cols = rows[0].length;
  let widths;
  if (cols === 4) widths = [0.43, 0.19, 0.19, 0.19];
  else if (cols === 2) widths = rows.some(r => r[1].length > 120) ? [0.24, 0.76] : [0.36, 0.64];
  else widths = Array(cols).fill(1 / cols);
  const dx = widths.map(x => Math.round(x * TEXT_WIDTH));
  dx[dx.length - 1] += TEXT_WIDTH - dx.reduce((a, b) => a + b, 0);
  const border = { style: BorderStyle.SINGLE, size: 4, color: LINE };
  return new Table({
    width: { size: TEXT_WIDTH, type: WidthType.DXA }, columnWidths: dx, visuallyRightToLeft: L.rtl,
    borders: { top: border, bottom: border, left: border, right: border, insideHorizontal: border, insideVertical: border },
    rows: rows.map((r, ri) => new TableRow({
      tableHeader: ri === 0, cantSplit: true,
      children: r.map((c, ci) => new TableCell({
        width: { size: dx[ci], type: WidthType.DXA },
        shading: ri === 0 ? { type: ShadingType.CLEAR, fill: 'F3EAE0', color: 'auto' } : undefined,
        margins: { top: 60, bottom: 60, left: 100, right: 100 },
        children: [new Paragraph({ bidirectional: L.rtl, alignment: (cols === 4 && ci > 0) ? AlignmentType.CENTER : (L.rtl ? AlignmentType.RIGHT : AlignmentType.LEFT),
          children: runs(c, L, ri === 0 ? { bold: true, size: 19 } : { size: 19 }) })],
      })),
    })),
  });
}

function build(lang) {
  const L = LANG[lang];
  const md = fs.readFileSync(path.join(HERE, `${lang}.md`), 'utf8').split('\n');
  const body = [];
  const para = (text, opts = {}) => new Paragraph({ bidirectional: L.rtl, spacing: { after: 120, line: 300 }, children: runs(text, L), ...opts });
  let tableRows = null, numInstance = 0, inNumbered = false, firstH1 = true, skippedTitle = false;

  const flushTable = () => { if (tableRows) { body.push(table(tableRows, L)); body.push(new Paragraph({ spacing: { after: 120 }, children: [] })); tableRows = null; } };

  for (let i = 0; i < md.length; i++) {
    const raw = md[i];
    const line = raw.replace(/\s+$/, '');
    if (line.startsWith('|')) {
      if (/^\|[-\s|]+\|$/.test(line)) continue;
      const cells = line.slice(1, -1).split('|').map(s => s.trim());
      (tableRows = tableRows || []).push(cells);
      continue;
    }
    flushTable();
    if (line === '' ) { continue; }
    if (line === '---') { continue; }
    if (/^# /.test(line)) {
      if (!skippedTitle) { skippedTitle = true; continue; } // the document title is the cover
      inNumbered = false;
      body.push(new Paragraph({ heading: HeadingLevel.HEADING_1, bidirectional: L.rtl, pageBreakBefore: !firstH1 || true, children: runs(line.slice(2), L) }));
      firstH1 = false;
      continue;
    }
    if (/^## /.test(line)) { inNumbered = false; body.push(new Paragraph({ heading: HeadingLevel.HEADING_2, bidirectional: L.rtl, keepNext: true, children: runs(line.slice(3), L) })); continue; }
    if (/^### /.test(line)) { inNumbered = false; body.push(new Paragraph({ heading: HeadingLevel.HEADING_3, bidirectional: L.rtl, keepNext: true, children: runs(line.slice(4), L) })); continue; }
    let m;
    if ((m = line.match(/^!\[([^\]]*)\]\(([^)]+)\)$/))) { body.push(...image(m[2], m[1], L, m[2].includes('phone') ? 300 : 600)); continue; }
    if (line.startsWith('> ')) {
      body.push(new Paragraph({ bidirectional: L.rtl, spacing: { before: 60, after: 160 }, shading: { type: ShadingType.CLEAR, fill: TINT, color: 'auto' },
        border: { [L.rtl ? 'right' : 'left']: { style: BorderStyle.SINGLE, size: 18, color: ACCENT, space: 8 } }, children: runs(line.slice(2), L) }));
      continue;
    }
    if ((m = line.match(/^(\s*)(\d+)\. (.*)$/))) {
      /* the number is written, not generated: every viewer shows it the same */
      if (!inNumbered) { numInstance++; inNumbered = true; }
      body.push(new Paragraph({ bidirectional: L.rtl, indent: { start: 500, hanging: 360 }, spacing: { after: 80, line: 300 },
        children: [...runs(m[2] + '.', L, { bold: true, color: ACCENT }), ...runs('\t' + m[3], L)], tabStops: [{ type: 'left', position: 500 }] }));
      continue;
    }
    if ((m = line.match(/^(\s*)- (.*)$/))) {
      const level = m[1].length >= 2 ? 1 : 0;
      if (level === 0 && !m[1].length) inNumbered = inNumbered && false;
      body.push(new Paragraph({ bidirectional: L.rtl, numbering: { reference: 'bullets', level }, spacing: { after: 60, line: 290 }, children: runs(m[2], L) }));
      continue;
    }
    if (i === 2 && /^\*[^*].*\*$/.test(line)) continue; // the subtitle is on the cover
    if (/^\*[^*].*\*$/.test(line)) { inNumbered = false; body.push(para(line.slice(1, -1), { children: runs(line.slice(1, -1), L, { italics: true, color: MUTED }) })); continue; }
    inNumbered = false;
    body.push(para(line));
  }
  flushTable();

  const logo = fs.readFileSync(path.join(HERE, 'img/logo.jpg'));
  const [lw, lh] = pngSize(logo);
  const cover = [
    new Paragraph({ spacing: { before: 2400 }, alignment: AlignmentType.CENTER, children: [new ImageRun({ type: 'jpg', data: logo, transformation: { width: 220, height: Math.round(220 * lh / lw) }, altText: { title: 'TWIZA', description: 'TWIZA', name: 'logo' } })] }),
    new Paragraph({ spacing: { before: 600, after: 200 }, alignment: AlignmentType.CENTER, bidirectional: L.rtl, children: runs(L.title, L, { size: 52, bold: true, color: INK }) }),
    new Paragraph({ alignment: AlignmentType.CENTER, bidirectional: L.rtl, spacing: { after: 400 }, children: runs(L.subtitle, L, { size: 30, color: ACCENT }) }),
    new Paragraph({ alignment: AlignmentType.CENTER, bidirectional: L.rtl, children: runs(md[2].replace(/^\*|\*$/g, ''), L, { size: 22, color: MUTED }) }),
    new Paragraph({ spacing: { before: 1600 }, alignment: AlignmentType.CENTER, bidirectional: L.rtl, children: runs(L.date, L, { size: 20, color: MUTED }) }),
    new Paragraph({ children: [new PageBreak()] }),
    new Paragraph({ bidirectional: L.rtl, spacing: { after: 240 }, children: runs(L.toc, L, { size: 36, bold: true, color: ACCENT }) }),
    new TableOfContents(L.toc, { hyperlink: true, headingStyleRange: '1-2' }),
    new Paragraph({ bidirectional: L.rtl, spacing: { before: 200 }, children: runs(L.tocNote, L, { size: 17, italics: true, color: MUTED }) }),
  ];

  const rfont = { ascii: L.font, hAnsi: L.font, cs: 'Arial' };
  const doc = new Document({
    creator: 'TWIZA', title: L.title, description: L.subtitle, features: { updateFields: true },
    styles: {
      default: { document: { run: { font: rfont, size: 21, color: INK, rightToLeft: L.rtl }, paragraph: { spacing: { line: 300 } } } },
      paragraphStyles: [
        { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true,
          run: { size: 36, bold: true, color: ACCENT, font: rfont }, paragraph: { spacing: { before: 0, after: 280 }, outlineLevel: 0 } },
        { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true,
          run: { size: 28, bold: true, color: INK, font: rfont }, paragraph: { spacing: { before: 360, after: 160 }, outlineLevel: 1,
            border: { bottom: { style: BorderStyle.SINGLE, size: 6, color: LINE, space: 4 } } } },
        { id: 'Heading3', name: 'Heading 3', basedOn: 'Normal', next: 'Normal', quickFormat: true,
          run: { size: 24, bold: true, color: ACCENT, font: rfont }, paragraph: { spacing: { before: 240, after: 120 }, outlineLevel: 2 } },
      ],
    },
    numbering: { config: [
      { reference: 'bullets', levels: [
        { level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.START, style: { paragraph: { indent: { start: 500, hanging: 280 } } } },
        { level: 1, format: LevelFormat.BULLET, text: '◦', alignment: AlignmentType.START, style: { paragraph: { indent: { start: 1000, hanging: 280 } } } } ] },
      { reference: 'steps', levels: [
        { level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.START, style: { paragraph: { indent: { start: 500, hanging: 360 } } } } ] },
    ] },
    sections: [{
      properties: { page: { size: { width: 11906, height: 16838 }, margin: { top: 1134, bottom: 1134, left: 1134, right: 1134, header: 600, footer: 600 } }, titlePage: true },
      headers: { first: new Header({ children: [] }), default: new Header({ children: [new Paragraph({ alignment: AlignmentType.CENTER, bidirectional: L.rtl, children: runs(L.header, L, { size: 16, color: MUTED }) })] }) },
      footers: { first: new Footer({ children: [] }), default: new Footer({ children: [new Paragraph({ alignment: AlignmentType.CENTER, bidirectional: L.rtl, children: [
        ...runs(L.page + ' ', L, { size: 16, color: MUTED }),
        new TextRun({ children: [PageNumber.CURRENT], size: 16, color: MUTED }),
        ...runs(' ' + L.of + ' ', L, { size: 16, color: MUTED }),
        new TextRun({ children: [PageNumber.TOTAL_PAGES], size: 16, color: MUTED }),
      ] })] }) },
      children: [...cover, ...body],
    }],
  });
  return Packer.toBuffer(doc).then(buf => { const f = path.join(OUT, L.file); fs.writeFileSync(f, buf); console.log(f, buf.length); });
}

Promise.all(['fr', 'ar'].map(build)).catch(e => { console.error(e); process.exit(1); });
