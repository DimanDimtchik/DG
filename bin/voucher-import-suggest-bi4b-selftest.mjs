#!/usr/bin/env node
/**
 * BI4b/BI4c — Vorschlagsqualität gegen Fixtures (XML / Text-PDF / Scan-OCR-Notiz).
 * BI4c-Abnahme = dieser Lauf + Ergebnisnotiz in docs/IMPORT-BELEGE-TODO.md.
 * Usage: node bin/voucher-import-suggest-bi4b-selftest.mjs
 *        node bin/voucher-import-suggest-bi4c-selftest.mjs
 */
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { analyzeInvoiceText, parseReceiptAmount } from '../assets/js/vendor/receipt-parse-core.mjs';
import { parseEInvoiceXml } from '../assets/js/vendor/dg-einvoice-xml.mjs';
import {
  finalizeSuggestion,
  suggestionFromAnalysis,
} from '../assets/js/buchhaltung-import.mjs';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const belegeDir = join(root, 'docs/testdata/import-fixtures/belege');

let fail = 0;
function assert(cond, msg) {
  if (!cond) {
    fail += 1;
    console.error('FAIL:', msg);
  } else {
    console.log('OK:', msg);
  }
}

function expectFields(label, got, want) {
  for (const [key, value] of Object.entries(want)) {
    assert(String(got[key] ?? '') === String(value), `${label}.${key}=${JSON.stringify(got[key])} want ${value}`);
  }
}

// --- A: XRechnung XML ---
const xml = readFileSync(join(belegeDir, 'xrechnung-demo.xml'), 'utf8');
const xmlSuggestion = finalizeSuggestion(parseEInvoiceXml(xml, 'xrechnung-demo.xml'), 'E-Rechnung (XML)', xml);
expectFields('xml', xmlSuggestion, {
  invoiceNumber: 'RE-2026-1001',
  invoiceDate: '2026-03-15',
  netAmount: '100.00',
  vatAmount: '19.00',
  grossAmount: '119.00',
  taxPercent: '19',
  vatId: 'DE998877665',
});

// --- B: Text-PDF-Beschreibung ---
const textRaw = readFileSync(join(belegeDir, 'text-pdf-beschreibung.txt'), 'utf8');
const textBody = textRaw
  .split(/\r?\n/)
  .filter((line) => !line.startsWith('#'))
  .join('\n');
const textSuggestion = finalizeSuggestion(
  suggestionFromAnalysis(analyzeInvoiceText(textBody), 'textlayer'),
  'Digitales PDF (Textebene)',
  textBody,
);
expectFields('text', textSuggestion, {
  invoiceNumber: 'TR-77821',
  invoiceDate: '2026-04-08',
  netAmount: '90.00',
  vatAmount: '17.10',
  grossAmount: '107.10',
  taxPercent: '19',
  vatId: 'DE112233445',
});

// --- C: Scan-OCR aus scan-notiz.md ---
const scanNote = readFileSync(join(belegeDir, 'scan-notiz.md'), 'utf8');
const scanMatch = scanNote.match(/```([\s\S]*?)```/);
const scanBody = (scanMatch?.[1] || '').trim();
assert(scanBody.includes('Rechnunqsnummer'), 'scan fixture block present');
const scanSuggestion = finalizeSuggestion(
  suggestionFromAnalysis(analyzeInvoiceText(scanBody), 'ocr'),
  'Scan (OCR)',
  scanBody,
);
expectFields('scan', scanSuggestion, {
  invoiceNumber: 'RH-4409',
  invoiceDate: '2026-05-22',
  netAmount: '185.00',
  vatAmount: '35.15',
  grossAmount: '220.15',
  taxPercent: '19',
  vatId: 'DE556677889',
});

assert(parseReceiptAmount('185,OO') === 185, 'parseReceiptAmount 185,OO');
assert(parseReceiptAmount('22O,15') === 220.15, 'parseReceiptAmount 22O,15');

if (fail) {
  console.error(`voucher-import-suggest-bi4b-selftest FAILED (${fail})`);
  process.exit(1);
}
console.log('voucher-import-suggest-bi4b-selftest OK (BI4b/BI4c fixtures)');
