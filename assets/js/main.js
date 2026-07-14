// ── ATCRMS Main JavaScript ──────────────────────────────────

// Nigeria Tax Act (NTA) 2025 PAYE bands (mirrors PHP engine)
const TAX_BANDS = [
  { limit: 800000,     rate: 0.00 },
  { limit: 2200000,    rate: 0.15 },
  { limit: 9000000,    rate: 0.18 },
  { limit: 13000000,   rate: 0.21 },
  { limit: 25000000,   rate: 0.23 },
  { limit: Infinity,   rate: 0.25 },
];
const RENT_RELIEF_RATE = 0.20;
const RENT_RELIEF_CAP  = 500000;

function computePAYE(gross, annualRent = 0) {
  gross = parseFloat(gross) || 0;
  annualRent = parseFloat(annualRent) || 0;
  const rentRelief = Math.min(RENT_RELIEF_RATE * Math.max(0, annualRent), RENT_RELIEF_CAP);
  const taxable  = Math.max(0, gross - rentRelief);
  let annualTax  = 0, remaining = taxable;
  const bands    = [];

  for (const b of TAX_BANDS) {
    if (remaining <= 0) break;
    const amt = Math.min(remaining, b.limit);
    const tax = amt * b.rate;
    annualTax += tax;
    remaining -= amt;
    if (amt > 0) bands.push({ rate: (b.rate * 100).toFixed(0) + '%', amt, tax });
  }

  return {
    gross, rentRelief, cra: rentRelief, taxable, annualTax,
    monthly:  annualTax / 12,
    effRate:  gross > 0 ? (annualTax / gross) * 100 : 0,
    bands,
  };
}

function fmtNaira(n) {
  return '₦' + (parseFloat(n) || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// ── Live PAYE Preview ────────────────────────────────────────
function updatePayePreview(gross) {
  const box = document.getElementById('paye-preview');
  if (!box) return;

  const n = parseFloat(String(gross).replace(/,/g, '')) || 0;
  if (n <= 0) { box.style.display = 'none'; return; }

  const rentEl = document.getElementById('rent-input');
  const rent = rentEl ? (parseFloat(String(rentEl.value).replace(/,/g, '')) || 0) : 0;
  const r = computePAYE(n, rent);
  box.style.display = 'block';

  const set = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
  set('prev-monthly',   fmtNaira(r.monthly));
  set('prev-annual',    fmtNaira(r.annualTax));
  set('prev-effrate',   r.effRate.toFixed(2) + '%');
  set('prev-cra',       fmtNaira(r.rentRelief));
  set('prev-taxable',   fmtNaira(r.taxable));

  // AI next-year projection (mirrors PHP ai_predictNextYearPAYE, 8% growth)
  const growth = 0.08;
  const future = computePAYE(n * (1 + growth), rent * (1 + growth));
  set('ai-next-annual',  fmtNaira(future.annualTax));
  set('ai-next-monthly', fmtNaira(future.monthly));
  const delta = future.annualTax - r.annualTax;
  const deltaPct = r.annualTax > 0 ? (delta / r.annualTax) * 100 : 0;
  set('ai-next-delta', (delta >= 0 ? '+' : '') + fmtNaira(delta) + ' (' + deltaPct.toFixed(1) + '%)');

  const tbody = document.getElementById('prev-bands');
  if (tbody) {
    tbody.innerHTML = r.bands.map((b, i) =>
      `<tr><td>Band ${i+1}</td><td><strong>${b.rate}</strong></td><td class="mono">${fmtNaira(b.amt)}</td><td class="mono">${fmtNaira(b.tax)}</td></tr>`
    ).join('') +
    `<tr class="table-success fw-bold"><td colspan="3">Annual Tax</td><td class="mono">${fmtNaira(r.annualTax)}</td></tr>
     <tr class="table-info fw-bold"><td colspan="3">Monthly PAYE (÷12)</td><td class="mono">${fmtNaira(r.monthly)}</td></tr>`;
  }
}

// Attach to salary input on page load
document.addEventListener('DOMContentLoaded', () => {
  const salaryInput = document.getElementById('salary-input');
  const rentInput   = document.getElementById('rent-input');
  if (salaryInput) {
    salaryInput.addEventListener('input', e => updatePayePreview(e.target.value));
    if (rentInput) rentInput.addEventListener('input', () => updatePayePreview(salaryInput.value));
    if (salaryInput.value) updatePayePreview(salaryInput.value);
  }

  // Tooltips
  document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => new bootstrap.Tooltip(el));

  // Auto-dismiss alerts after 4s
  document.querySelectorAll('.alert.alert-dismissible').forEach(el => {
    setTimeout(() => { el.classList.remove('show'); }, 4000);
  });
});
