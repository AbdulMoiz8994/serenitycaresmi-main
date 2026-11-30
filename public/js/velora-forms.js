/*
 * Serenity Cares forms engine — fills the agency's fillable PDFs from chart data in the browser.
 * Field names in every library PDF are the prefill keys (client_*, cg_*, agency_*, asw_*, ...),
 * so one generic filler works for all forms. Requires pdf-lib (window.PDFLib).
 */
(function (root) {
  const L = () => (root.PDFLib || (typeof require !== 'undefined' ? require('pdf-lib') : null));

  function truthy(v) {
    if (v === true || v === 1) return true;
    if (typeof v === 'string') return ['1', 'true', 'yes', 'y', 'on', 'x'].includes(v.trim().toLowerCase());
    return false;
  }

  const FAST_LOAD = { ignoreEncryption: true, parseSpeed: Infinity };
  const FAST_SAVE = { useObjectStreams: false, objectsPerTick: Infinity };

  async function fillPdf(bytes, data, opts = {}) {
    const { PDFDocument, StandardFonts, PDFTextField, PDFCheckBox, PDFRadioGroup, PDFDropdown } = L();
    const pdf = await PDFDocument.load(bytes, FAST_LOAD);
    const form = pdf.getForm();
    const font = await pdf.embedFont(StandardFonts.Helvetica);
    const images = {};
    for (const [key, img] of Object.entries(opts.images || {})) {
      if (!img) continue;
      const bytes = img.bytes || img;
      const jpg = img.type && /jpe?g/i.test(img.type);
      try { images[key] = jpg ? await pdf.embedJpg(bytes) : await pdf.embedPng(bytes); } catch (e) { /* unreadable image: leave the line blank */ }
    }
    const filled = [];
    for (const field of form.getFields()) {
      const name = field.getName();
      // Signature images (e.g. the agency rep signature) are stamped into the field's box.
      if (images[name]) {
        for (const w of field.acroField.getWidgets()) {
          const r = w.getRectangle();
          const wref = pdf.context.getObjectRef(w.dict);
          const page = pdf.getPages().find(p => {
            const annots = p.node.Annots();
            return annots && wref && annots.asArray().some(a => a === wref || String(a) === String(wref));
          }) || pdf.getPages()[0];
          const img = images[name];
          const scale = Math.min(r.width / img.width, (r.height + 6) / img.height);
          page.drawImage(img, { x: r.x + 2, y: r.y - 2, width: img.width * scale, height: img.height * scale });
        }
        filled.push(name);
        continue;
      }
      if (!(name in data)) continue;
      const v = data[name];
      if (v === null || v === undefined || v === '') continue;
      try {
        if (field instanceof PDFTextField) {
          let text = String(v);
          const rects = field.acroField.getWidgets().map(x => x.getRectangle());
          const boxW = Math.min(...rects.map(r => r.width)) - 6;
          const boxH = Math.min(...rects.map(r => r.height));
          const multi = field.isMultiline();
          // One readable size everywhere: scaled to the box, 10.5–12pt; long values shrink only as needed.
          let size = multi ? 11 : Math.max(Math.min(10.5, boxH - 1.5), Math.min(12, Math.round(boxH * 0.8 * 2) / 2));
          if (multi) {
            // Pre-wrap: pdf-lib drops text that needs automatic wrapping in some boxes.
            text = text.split('\n').map(line => {
              const words = line.split(/\s+/); const out = []; let cur = '';
              for (const wd of words) {
                const t = cur ? cur + ' ' + wd : wd;
                if (font.widthOfTextAtSize(t, size) > boxW && cur) { out.push(cur); cur = wd; } else { cur = t; }
              }
              out.push(cur); return out.join('\n');
            }).join('\n');
            const lines = text.split('\n').length;
            while (size > 8 && lines * size * 1.2 > boxH) size -= 0.5;
          } else {
            const tw = font.widthOfTextAtSize(text, size);
            if (tw > boxW && boxW > 0) size = Math.max(6, Math.floor((size * boxW / tw) * 10) / 10);
          }
          const ml = field.getMaxLength();
          if (ml !== undefined && text.length > ml) field.setMaxLength(undefined);
          field.setFontSize(size);
          field.setText(text);
        } else if (field instanceof PDFCheckBox) {
          truthy(v) ? field.check() : field.uncheck();
        } else if (field instanceof PDFRadioGroup) {
          const opt = field.getOptions().find(o => o.toLowerCase() === String(v).toLowerCase());
          if (opt) field.select(opt);
        } else if (field instanceof PDFDropdown) {
          field.select(String(v));
        } else {
          continue;
        }
        filled.push(name);
      } catch (e) { /* a single odd field never blocks the packet */ }
    }
    form.updateFieldAppearances(font);
    if (opts.flatten) {
      form.flatten();
      // flatten() can leave dangling widget refs in /Annots — prune them so every viewer opens it cleanly
      const { PDFName } = L();
      for (const page of pdf.getPages()) {
        const annots = page.node.Annots();
        if (!annots) continue;
        const keep = annots.asArray().filter(r => { try { return !!pdf.context.lookup(r); } catch (e) { return false; } });
        if (keep.length === 0) page.node.delete(PDFName.of('Annots'));
        else page.node.set(PDFName.of('Annots'), pdf.context.obj(keep));
      }
    }
    const out = await pdf.save(FAST_SAVE);
    return { bytes: out, filled, pages: pdf.getPageCount() };
  }

  async function mergePdfs(list) {
    const { PDFDocument } = L();
    const out = await PDFDocument.create();
    for (const b of list) {
      const src = await PDFDocument.load(b, FAST_LOAD);
      const pages = await out.copyPages(src, src.getPageIndices());
      pages.forEach(p => out.addPage(p));
    }
    return out.save(FAST_SAVE);
  }

  // ranges: [{from: 1, to: 2}, ...] (1-based, inclusive)
  async function splitPdf(bytes, ranges) {
    const { PDFDocument } = L();
    const src = await PDFDocument.load(bytes, FAST_LOAD);
    const parts = [];
    for (const r of ranges) {
      const doc = await PDFDocument.create();
      const idx = [];
      for (let i = r.from; i <= r.to; i++) if (i >= 1 && i <= src.getPageCount()) idx.push(i - 1);
      if (!idx.length) { parts.push(null); continue; }
      const pages = await doc.copyPages(src, idx);
      pages.forEach(p => doc.addPage(p));
      parts.push(await doc.save(FAST_SAVE));
    }
    return parts;
  }

  async function pageCount(bytes) {
    const { PDFDocument } = L();
    return (await PDFDocument.load(bytes, FAST_LOAD)).getPageCount();
  }

  const api = { fillPdf, mergePdfs, splitPdf, pageCount, truthy };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  root.SerenitycaresmiForms = api;
  // Legacy alias — older Blade snippets still call VeloraForms
  root.VeloraForms = api;
})(typeof window !== 'undefined' ? window : globalThis);
