/*
 * App-wide input helpers (loaded by layouts/home):
 *
 * 1. Money fields show as Rupiah while typing ("Rp 1.250.000"). A field counts as
 *    money when its name or id mentions amount / budget / price / cost / salary /
 *    total / nominal / value / plan / tax, or it carries data-money; data-no-money
 *    opts out. Page scripts keep working: reading input.value (or $(input).val())
 *    gives the plain number ("1250000"), setting it formats, and a submitted form
 *    (normal post, FormData or jQuery serialize) sends the plain number.
 * 2. Other number fields accept digits only (plus a decimal point when the field's
 *    step allows decimals, and a minus sign when min is negative).
 * 3. Dropdowns with 8 or more choices get a search box (Select2), also inside
 *    modals and when the choices are loaded later. data-no-search opts out.
 */
(function () {
  'use strict';

  var MONEY = /(amount|budget|price|cost|salary|total|nominal|value|_plan\b|plan\]|\btax\b|\[tax\]|tax_amount)/i;
  var NOT_MONEY = /(rate|qty|quantity|year|level|order|capacity|percent|count|number|mileage|site|day|month|week|_id\b|\[id\])/i;
  var SEARCH_FROM = 8;
  var nativeValue = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
  var moneyDone = new WeakSet();

  /* ---------------- money ---------------- */

  function isMoney(el) {
    if (el.hasAttribute('data-no-money')) return false;
    if (el.hasAttribute('data-money')) return true;
    if (el.type !== 'number') return false;
    var key = (el.name || '') + ' ' + (el.id || '');
    var plain = key.replace(/([a-z])([A-Z])/g, '$1_$2'); // lineUnitCost -> line_Unit_Cost
    return MONEY.test(plain) && !NOT_MONEY.test(plain);
  }

  function allowsDecimals(el) {
    var step = el.getAttribute('data-money-step') || el.getAttribute('step') || '1';
    return step === 'any' || /\.\d*[1-9]/.test(step);
  }

  function group(intDigits) {
    return intDigits.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  /** Plain number ("1250000.5") -> shown text ("Rp 1.250.000,5"). */
  function show(raw, decimals) {
    if (raw === null || raw === undefined) return '';
    var s = String(raw).trim();
    if (s === '' || isNaN(Number(s))) return '';
    var neg = s.charAt(0) === '-';
    var parts = s.replace('-', '').split('.');
    var frac = decimals ? (parts[1] || '').slice(0, 2).replace(/0+$/, '') : '';
    if (!decimals && parts[1] && Number('0.' + parts[1]) >= 0.5) parts[0] = String(BigInt(parts[0] || '0') + 1n);
    return 'Rp ' + (neg ? '-' : '') + group(parts[0] || '0') + (frac ? ',' + frac : '');
  }

  /** Shown text ("Rp 1.250.000,5") -> plain number ("1250000.5"), '' when empty. */
  function plain(text) {
    var s = String(text || '');
    var neg = /-/.test(s);
    var cut = s.split(',');
    var int = cut[0].replace(/\D/g, '');
    var frac = cut.length > 1 ? cut[1].replace(/\D/g, '') : '';
    if (int === '' && frac === '') return '';
    return (neg ? '-' : '') + (int.replace(/^0+(?=\d)/, '') || '0') + (frac ? '.' + frac : '');
  }

  function enhanceMoney(el) {
    if (moneyDone.has(el)) return;
    moneyDone.add(el);
    var decimals = allowsDecimals(el);
    var negative = Number(el.getAttribute('min')) < 0;
    // a copy of an already formatted field holds shown text, a fresh one a plain number
    var start = el.getAttribute('data-money-on') ? plain(nativeValue.get.call(el)) : nativeValue.get.call(el);

    if (el.hasAttribute('step')) el.setAttribute('data-money-step', el.getAttribute('step'));
    el.type = 'text';
    el.setAttribute('inputmode', decimals ? 'decimal' : 'numeric');
    el.setAttribute('autocomplete', 'off');
    el.setAttribute('data-money-on', '1');
    el.classList.add('erp-money');

    Object.defineProperty(el, 'value', {
      configurable: true,
      get: function () { return plain(nativeValue.get.call(el)); },
      set: function (v) { nativeValue.set.call(el, show(v, decimals)); }
    });
    el.value = start;

    el.addEventListener('input', function () {
      var text = nativeValue.get.call(el);
      var caret = el.selectionStart == null ? text.length : el.selectionStart;
      var digitsBefore = text.slice(0, caret).replace(/[^\d,]/g, '').length;

      var cut = text.split(',');
      var int = cut[0].replace(/\D/g, '');
      var hasComma = decimals && cut.length > 1;
      var frac = hasComma ? cut.slice(1).join('').replace(/\D/g, '').slice(0, 2) : '';
      var neg = negative && /-/.test(cut[0]);
      var out = (int === '' && !hasComma) ? (neg ? 'Rp -' : '') : 'Rp ' + (neg ? '-' : '') + group(int || '0') + (hasComma ? ',' + frac : '');
      if (out === nativeValue.get.call(el)) return;
      nativeValue.set.call(el, out);

      // keep the caret after the same number of digits
      var pos = 0, seen = 0;
      while (pos < out.length && seen < digitsBefore) { if (/[\d,]/.test(out.charAt(pos))) seen++; pos++; }
      if (seen === 0) pos = out.length && out.indexOf('Rp ') === 0 ? 3 + (neg ? 1 : 0) : 0;
      try { el.setSelectionRange(pos, pos); } catch (e) { /* not focusable */ }
    });
  }

  function plainMoney(form, fd) {
    var byName = {};
    Array.prototype.forEach.call(form.querySelectorAll('input.erp-money[name]'), function (el) {
      if (el.disabled) return;
      (byName[el.name] = byName[el.name] || []).push(el.value);
    });
    Object.keys(byName).forEach(function (name) {
      fd.delete(name);
      byName[name].forEach(function (v) { fd.append(name, v); });
    });
  }

  // normal post: the browser builds the form data and lets us adjust it
  document.addEventListener('formdata', function (e) { plainMoney(e.target, e.formData); }, true);

  // new FormData(form) in page scripts
  var NativeFormData = window.FormData;
  if (NativeFormData) {
    var PatchedFormData = function (form, submitter) {
      var fd = arguments.length > 1 ? new NativeFormData(form, submitter) : (form ? new NativeFormData(form) : new NativeFormData());
      if (form && form.nodeName === 'FORM') plainMoney(form, fd);
      return fd;
    };
    PatchedFormData.prototype = NativeFormData.prototype;
    window.FormData = PatchedFormData;
  }

  /* ---------------- number fields: digits only ---------------- */

  function numberRules(el) {
    var step = el.getAttribute('step') || '1';
    return { decimal: step === 'any' || /\.\d*[1-9]/.test(step), negative: Number(el.getAttribute('min')) < 0 };
  }

  document.addEventListener('keydown', function (e) {
    var el = e.target;
    if (!(el instanceof HTMLInputElement) || el.type !== 'number' || e.ctrlKey || e.metaKey || e.altKey || e.key.length !== 1) return;
    var r = numberRules(el);
    if (/\d/.test(e.key)) return;
    if ((e.key === '.' || e.key === ',') && r.decimal) return;
    if (e.key === '-' && r.negative) return;
    e.preventDefault();
  }, true);

  document.addEventListener('paste', function (e) {
    var el = e.target;
    if (!(el instanceof HTMLInputElement) || el.type !== 'number') return;
    var text = (e.clipboardData || window.clipboardData).getData('text');
    var r = numberRules(el);
    var clean = text.replace(r.decimal ? /[^\d.,-]/g : /[^\d-]/g, '').replace(',', '.');
    if (!r.negative) clean = clean.replace(/-/g, '');
    if (clean !== text) {
      e.preventDefault();
      if (clean !== '' && !isNaN(Number(clean))) { el.value = clean; el.dispatchEvent(new Event('input', { bubbles: true })); }
    }
  }, true);

  // stop the mouse wheel from changing a focused number field by accident
  document.addEventListener('wheel', function (e) {
    if (e.target instanceof HTMLInputElement && e.target.type === 'number' && document.activeElement === e.target) e.target.blur();
  }, { passive: true });

  /* ---------------- dropdowns with a search box ---------------- */

  var $ = window.jQuery;
  var hasSelect2 = !!($ && $.fn && $.fn.select2);
  var selectHooked = new WeakSet();

  if ($) {
    // Select2 fires change through jQuery only; send a real change event instead so
    // listeners added with addEventListener hear it too (jQuery ones still run once).
    var previous = $.event.special.change || {};
    $.event.special.change = $.extend({}, previous, {
      trigger: function (event) {
        if (this.nodeName === 'SELECT' && !event.namespace && $(this).data('select2')) {
          this.dispatchEvent(new Event('change', { bubbles: true }));
          return false;
        }
        return previous.trigger ? previous.trigger.apply(this, arguments) : undefined;
      }
    });
    // $(select).val(x) without .trigger('change'): refresh what Select2 shows
    var selectHook = $.valHooks.select;
    if (selectHook && selectHook.set) {
      var setSelect = selectHook.set;
      selectHook.set = function (elem, value) {
        var out = setSelect.apply(this, arguments);
        if ($(elem).data('select2')) setTimeout(function () { $(elem).trigger('change.select2'); }, 0);
        return out;
      };
    }
  }

  function wantsSearch(sel) {
    if (!hasSelect2 || sel.hasAttribute('data-no-search') || sel.classList.contains('select2-hidden-accessible')) return false;
    if (sel.closest('.dataTables_length, .dataTables_wrapper .dataTables_filter, [data-no-search]')) return false;
    if (sel.size > 1 && !sel.multiple) return false;
    return sel.options.length >= SEARCH_FROM;
  }

  function enhanceSelect(sel) {
    if (!wantsSearch(sel)) return;
    var modal = sel.closest('.modal');
    var first = sel.options[0];
    var placeholder = first && first.value === '' ? first.text : undefined;
    $(sel).select2({
      theme: 'bootstrap-5',
      width: sel.style.width ? 'style' : '100%',
      dropdownParent: modal ? $(modal) : $(document.body),
      placeholder: placeholder,
      allowClear: false,
      language: { noResults: function () { return 'Tidak ditemukan'; }, searching: function () { return 'Mencari...'; } }
    });
    if (selectHooked.has(sel)) return;
    selectHooked.add(sel);
    // page scripts that set the value directly: refresh what Select2 shows
    ['value', 'selectedIndex'].forEach(function (prop) {
      var d = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, prop);
      Object.defineProperty(sel, prop, {
        configurable: true,
        get: function () { return d.get.call(sel); },
        set: function (v) { d.set.call(sel, v); if ($(sel).data('select2')) $(sel).trigger('change.select2'); }
      });
    });
  }

  /* ---------------- wiring ---------------- */

  function maybeMoney(el) {
    if (isMoney(el) || (el.hasAttribute('data-money-on') && !el.hasAttribute('data-no-money'))) enhanceMoney(el);
  }

  function scan(root) {
    if (!root.querySelectorAll) return;
    if (root.matches && root.matches('input')) maybeMoney(root);
    Array.prototype.forEach.call(root.querySelectorAll('input[type="number"], input[data-money], input[data-money-on]'), maybeMoney);
  }

  function scanSelects(root) {
    if (!hasSelect2 || !root.querySelectorAll) return;
    if (root.matches && root.matches('select')) enhanceSelect(root);
    Array.prototype.forEach.call(root.querySelectorAll('select'), enhanceSelect);
  }

  var selectsReady = false;
  var pendingSelects = new Set();
  var flush = null;

  new MutationObserver(function (records) {
    records.forEach(function (r) {
      if (r.type === 'attributes') {
        if (moneyDone.has(r.target) && r.attributeName === 'value') r.target.value = r.target.getAttribute('value');
        return;
      }
      Array.prototype.forEach.call(r.addedNodes, function (n) {
        if (n.nodeType !== 1) return;
        scan(n);
        if (selectsReady) pendingSelects.add(n);
      });
      // choices loaded into a dropdown later
      var sel = r.target.nodeName === 'SELECT' ? r.target : (r.target.parentNode && r.target.parentNode.nodeName === 'SELECT' ? r.target.parentNode : null);
      if (sel && selectsReady) {
        if ($(sel).data('select2')) $(sel).trigger('change.select2'); else pendingSelects.add(sel);
      }
    });
    if (selectsReady && pendingSelects.size && !flush) {
      flush = setTimeout(function () {
        var nodes = Array.from(pendingSelects); pendingSelects.clear(); flush = null;
        nodes.forEach(function (n) { if (n.isConnected) scanSelects(n); });
      }, 0);
    }
  }).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['value'] });

  function start() { scan(document); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();

  // after the page's own scripts (which may set up their own Select2) have run
  window.addEventListener('load', function () {
    setTimeout(function () { selectsReady = true; scanSelects(document); }, 0);
  });

  window.ErpInputs = { show: show, plain: plain, refresh: function (root) { scan(root || document); scanSelects(root || document); } };
})();
