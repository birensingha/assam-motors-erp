// AM247_WEBSITE_SERVICE_MANAGEMENT_V1
// Website templates must use data-am247-service="<service_key>" around service cards.
// Fields within cards can use data-am247-field="name|category|description|regular|payable|discount".
// This client updates presentation only; backend checkout must recompute the amount.
(function () {
  'use strict';
  const script = document.currentScript;
  if (!script || !script.src) return;
  const url = new URL('api/website-services.php', script.src);

  function money(paise) {
    return '₹' + (paise / 100).toLocaleString('en-IN', {
      minimumFractionDigits: 0, maximumFractionDigits: 2
    });
  }

  function disableBooking(card) {
    card.querySelectorAll('[data-am247-book],button[data-am247-book]').forEach(btn => {
      btn.disabled = true;
      btn.setAttribute('aria-disabled', 'true');
    });
  }

  function paint(card, item) {
    const map = {
      name: item.name,
      category: item.category,
      description: item.description,
      regular: money(item.regular_paise),
      payable: money(item.payable_paise),
      discount: (item.effective_discount_bps / 100).toFixed(2).replace(/\.?0+$/, '') + '%'
    };
    card.querySelectorAll('[data-am247-field]').forEach(el => {
      const field = el.getAttribute('data-am247-field');
      if (Object.prototype.hasOwnProperty.call(map, field)) el.textContent = map[field];
    });
    card.querySelectorAll('[data-am247-offer]').forEach(el => {
      el.hidden = !item.offer_enabled || item.effective_discount_bps === 0;
    });
    card.dataset.am247Sync = 'ok';
    card.dataset.am247PricePaise = String(item.payable_paise);
    card.querySelectorAll('[data-am247-book]').forEach(btn => {
      btn.disabled = false;
      btn.removeAttribute('aria-disabled');
    });
  }

  async function refresh() {
    const cards = [...document.querySelectorAll('[data-am247-service]')];
    if (!cards.length) return;
    const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin' });
    if (!response.ok) throw new Error('Website service catalog unavailable');
    const body = await response.json();
    if (!body || !Array.isArray(body.services)) throw new Error('Invalid service catalog');
    const byKey = new Map(body.services.map(s => [s.service_key, s]));
    for (const card of cards) {
      const key = card.dataset.am247Service;
      // Existing PDI booking uses the dedicated server-authoritative PDI client.
      if (key === 'pdi') continue;
      const item = byKey.get(key);
      if (!item) {
        card.dataset.am247Sync = 'not-published';
        disableBooking(card);
        card.hidden = true;
      } else {
        card.hidden = false;
        paint(card, item);
      }
    }
    document.dispatchEvent(new CustomEvent('am247:updated', { detail: { version: body.version } }));
  }

  document.addEventListener('DOMContentLoaded', () => {
    refresh().catch(() => {
      document.querySelectorAll('[data-am247-service]').forEach(card => {
        if (card.dataset.am247Service !== 'pdi') {
          card.dataset.am247Sync = 'error';
          disableBooking(card);
          card.querySelectorAll('[data-am247-field="payable"]').forEach(el => {
            el.textContent = 'Price temporarily unavailable';
          });
        }
      });
    });
  });
  window.AssamMotorsWebsiteServices = Object.freeze({ refresh });
})();