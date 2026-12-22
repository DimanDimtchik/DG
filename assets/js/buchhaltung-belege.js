(function () {
  'use strict';

  var config = window.dgBuchhaltungBelege || {};
  var apiUrl = config.apiUrl || '/api/voucher';
  var typeDescriptions = config.typeDescriptions || {};

  var listYear = document.getElementById('dg-voucher-year');
  var listType = document.getElementById('dg-voucher-type-filter');
  var listDocKind = document.getElementById('dg-voucher-doc-kind-filter');
  var listDocStatus = document.getElementById('dg-voucher-doc-status-filter');
  var listDocKindField = document.getElementById('dg-voucher-doc-kind-filter-field');
  var listDocStatusField = document.getElementById('dg-voucher-doc-status-filter-field');
  var listContact = document.getElementById('dg-voucher-contact-filter');
  var filterForm = document.getElementById('dg-belege-filter-form');

  function voucherTypeSupportsDocumentKind(type) {
    return type === 'income';
  }

  function syncListDocumentFilters() {
    if (!listType) {
      return;
    }
    var type = listType.value;
    var show = type === '' || voucherTypeSupportsDocumentKind(type);
    if (listDocKindField) {
      listDocKindField.hidden = !show;
    }
    if (listDocStatusField) {
      listDocStatusField.hidden = !show;
    }
    if (!show) {
      if (listDocKind) {
        listDocKind.value = '';
      }
      if (listDocStatus) {
        listDocStatus.value = '';
      }
    }
  }

  if (filterForm) {
    var yearSelect = filterForm.querySelector('select[name="year"]');
    var monthSelect = filterForm.querySelector('select[name="month"]');
    if (yearSelect) {
      yearSelect.addEventListener('change', function () {
        filterForm.submit();
      });
    }
    if (monthSelect) {
      monthSelect.addEventListener('change', function () {
        filterForm.submit();
      });
    }
    if (listContact) {
      listContact.addEventListener('change', function () {
        filterForm.submit();
      });
    }
    var actionable = filterForm.querySelector('input[name="actionable"]');
    if (actionable) {
      actionable.addEventListener('change', function () {
        filterForm.submit();
      });
    }
  }

  if (listYear && listType) {
    listYear.addEventListener('change', function () {
      listYear.form.submit();
    });
    listType.addEventListener('change', function () {
      syncListDocumentFilters();
      listType.form.submit();
    });
  }
  if (listDocKind) {
    listDocKind.addEventListener('change', function () {
      listDocKind.form.submit();
    });
  }
  if (listDocStatus) {
    listDocStatus.addEventListener('change', function () {
      listDocStatus.form.submit();
    });
  }
  syncListDocumentFilters();

  var form = document.getElementById('dg-voucher-form');
  if (!form) {
    return;
  }

  var readOnly = form.getAttribute('data-readonly') === '1';
  var grossInput = document.getElementById('dg-voucher-gross');
  var netInput = document.getElementById('dg-voucher-net');
  var taxTotalEl = document.getElementById('dg-voucher-tax-total');
  var taxRateEls = {
    0: document.getElementById('dg-voucher-tax-rate-0'),
    7: document.getElementById('dg-voucher-tax-rate-7'),
    19: document.getElementById('dg-voucher-tax-rate-19'),
  };
  var reverseChargeTypeSelect = document.getElementById('dg-voucher-reverse-charge-type');
  var taxKeyInput = document.getElementById('dg-voucher-tax-key');
  var bookingAmountHeader = document.getElementById('dg-voucher-booking-amount-header');
  var reverseChargeHint = document.getElementById('dg-voucher-reverse-charge-hint');
  var grossHint = document.getElementById('dg-voucher-gross-hint');
  var netHint = document.getElementById('dg-voucher-net-hint');
  var taxHint = document.getElementById('dg-voucher-tax-hint');
  var rcPanels = document.getElementById('dg-voucher-rc-panels');
  var rcPostingsBody = document.getElementById('dg-voucher-rc-postings-body');
  var rcUstvaBody = document.getElementById('dg-voucher-rc-ustva-body');
  var rcConfig = config.reverseCharge || {};
  var previewTimer = null;
  var contactSearch = document.getElementById('dg-voucher-contact-search');
  var contactIdInput = document.getElementById('dg-voucher-contact-id');
  var contactResults = document.getElementById('dg-voucher-contact-results');
  var supplierInput = document.getElementById('dg-voucher-supplier-name');
  var contactMatchWrap = document.getElementById('dg-voucher-contact-match');
  var contactMatchList = document.getElementById('dg-voucher-contact-match-list');
  var contactMatchHint = document.getElementById('dg-voucher-contact-match-hint');
  var contactMatchRun = document.getElementById('dg-voucher-contact-match-run');
  var contactMatchVatInput = document.getElementById('dg-voucher-match-vat-id');
  var contactMatchSupplierNumber = document.getElementById('dg-voucher-match-supplier-number');
  var draftIdInput = document.getElementById('dg-voucher-draft-id');
  var saveButton = document.getElementById('dg-voucher-save-btn');
  var contactHint = document.getElementById('dg-voucher-contact-hint');
  var typeSelect = document.getElementById('dg-voucher-type');
  var typeHint = document.getElementById('dg-voucher-type-hint');
  var documentKindSelect = document.getElementById('dg-voucher-document-kind');
  var documentKindField = document.getElementById('dg-voucher-document-kind-field');
  var documentStatusField = document.getElementById('dg-voucher-document-status-field');
  var documentStatusSelect = document.getElementById('dg-voucher-document-status');
  var bookingBody = document.getElementById('dg-voucher-booking-body');
  var bookingRowTemplate = document.getElementById('dg-voucher-booking-row-template');
  var bookingSumEl = document.getElementById('dg-voucher-booking-sum');
  var invoiceItemsSection = document.getElementById('dg-voucher-invoice-items-section');
  var invoiceItemsBody = document.getElementById('dg-voucher-invoice-items-body');
  var invoiceItemRowTemplate = document.getElementById('dg-voucher-invoice-item-row-template');
  var invoiceItemsSumEl = document.getElementById('dg-voucher-invoice-items-sum');
  var giftSection = document.getElementById('dg-voucher-gift-section');
  var giftBody = document.getElementById('dg-voucher-gift-body');
  var giftRowTemplate = document.getElementById('dg-voucher-gift-row-template');
  var giftSumEl = document.getElementById('dg-voucher-gift-sum');
  var giftAddBtn = document.getElementById('dg-voucher-gift-add');
  var giftSearchTimer = null;
  var bookingSection = document.getElementById('dg-voucher-booking-section');
  var incomeVoucherTypes = config.incomeVoucherTypes || ['income', 'income_reduction', 'credit'];
  var revenueAccounts = config.revenueAccounts || { 19: '8410', 7: '8334', 0: '8192' };
  var giftLiabilityAccount = String(config.giftLiabilityAccount || '1796');
  var giftLiabilityAccountName = String(config.giftLiabilityAccountName || dgScriptText('Ausgegebene Geschenkgutscheine'));
  var articleSearchTimer = null;
  var syncingBookingFromItems = false;

  var debounceTimer = null;

  function getVoucherType() {
    return typeSelect ? typeSelect.value : 'expense';
  }

  function getDocumentKind() {
    return documentKindSelect ? documentKindSelect.value : '';
  }

  function isBookableDocumentKind() {
    var voucherType = getVoucherType();
    if (voucherType !== 'income') {
      return true;
    }
    var kind = getDocumentKind();
    if (!kind) {
      return true;
    }
    var nonBookable = config.nonBookableDocumentKinds || [];
    return nonBookable.indexOf(kind) === -1;
  }

  function usesIncomeItems() {
    return incomeVoucherTypes.indexOf(getVoucherType()) !== -1;
  }

  function allowsSignedItemAmounts() {
    var t = getVoucherType();
    return t === 'income' || t === 'credit' || t === 'income_reduction' || t === 'expense_reduction';
  }

  function supportsAccrualUi() {
    if (!isBookableDocumentKind()) {
      return false;
    }
    var t = getVoucherType();
    return t === 'income' || t === 'expense' || t === 'expense_reduction';
  }

  function ensureDocumentKindForIncome() {
    if (!documentKindSelect || documentKindSelect.tagName !== 'SELECT') {
      return;
    }
    if (!voucherTypeSupportsDocumentKind(getVoucherType())) {
      return;
    }
    var kind = getDocumentKind();
    var byKind = config.documentStatusByKind || {};
    var options = config.documentKindOptions || {};
    if (!kind || !byKind[kind] || byKind[kind].length === 0) {
      var fallback = Object.keys(options).indexOf('invoice') >= 0
        ? 'invoice'
        : (Object.keys(options)[0] || 'invoice');
      documentKindSelect.value = fallback;
    }
  }

  function syncDocumentKindOptions() {
    if (!documentKindSelect || documentKindSelect.tagName !== 'SELECT') {
      return;
    }
    var isIncome = voucherTypeSupportsDocumentKind(getVoucherType());
    var options = config.documentKindOptions || {};
    var current = documentKindSelect.value;
    if (!isIncome) {
      documentKindSelect.innerHTML = '<option value=""></option>';
      documentKindSelect.value = '';
      documentKindSelect.disabled = true;
      return;
    }
    documentKindSelect.disabled = !!readOnly;
    documentKindSelect.innerHTML = '';
    Object.keys(options).forEach(function (key) {
      var option = document.createElement('option');
      option.value = key;
      option.textContent = options[key];
      if (key === current) {
        option.selected = true;
      }
      documentKindSelect.appendChild(option);
    });
    if (!documentKindSelect.value) {
      var fallback = Object.keys(options).indexOf('invoice') >= 0
        ? 'invoice'
        : (Object.keys(options)[0] || 'invoice');
      documentKindSelect.value = fallback;
    }
  }

  function syncDocumentLocaleField() {
    var field = document.getElementById('dg-voucher-document-locale-field');
    if (!field) {
      return;
    }
    var voucherType = getVoucherType();
    var show = voucherType === 'income' || voucherType === 'credit';
    field.hidden = !show;
    var select = document.getElementById('dg-voucher-document-locale');
    if (select) {
      select.disabled = !show;
    }
  }

  function syncDocumentKindField() {
    syncDocumentLocaleField();
    if (!documentKindField) {
      return;
    }
    var isIncome = voucherTypeSupportsDocumentKind(getVoucherType());
    documentKindField.hidden = !isIncome;
    syncDocumentKindOptions();
    ensureDocumentKindForIncome();
    syncDocumentStatusField();
    syncDocumentPositionTextsField();
    syncPaymentTermsSection();
  }

  function usesDocumentPositionTexts() {
    if (getVoucherType() !== 'income') {
      return false;
    }
    var kind = getDocumentKind();
    if (!kind) {
      return true;
    }
    return kind === 'offer'
      || kind === 'work_order'
      || kind === 'order_confirmation'
      || kind === 'delivery_note'
      || kind === 'partial_invoice'
      || kind === 'invoice'
      || kind === 'final_invoice';
  }

  var documentFooterInput = document.getElementById('dg-voucher-document-footer');
  var legalClausesPreviewWrap = document.getElementById('dg-voucher-legal-clauses-preview-wrap');
  var legalClausesPreviewEl = document.getElementById('dg-voucher-legal-clauses-preview');
  var legalClauseConfig = config.documentLegalClauses || {};
  var legalClauseSuggestionMap = legalClauseConfig.reverseChargeSuggestions || {};

  function getSelectedLegalClauseTexts() {
    var texts = [];
    document.querySelectorAll('.dg-voucher-legal-clause-input:checked').forEach(function (input) {
      var text = input.getAttribute('data-clause-text') || '';
      if (text.trim() !== '') {
        texts.push(text.trim());
      }
    });
    return texts;
  }

  function updateLegalClausesPreview() {
    if (!legalClausesPreviewEl) {
      return;
    }
    var parts = [];
    var freeText = documentFooterInput ? documentFooterInput.value.trim() : '';
    if (freeText !== '') {
      parts.push(freeText);
    }
    getSelectedLegalClauseTexts().forEach(function (text) {
      parts.push(text);
    });
    var combined = parts.join('\n\n');
    if (legalClausesPreviewWrap) {
      legalClausesPreviewWrap.hidden = combined === '';
    }
    legalClausesPreviewEl.textContent = combined;
  }

  function syncLegalClauseSuggestions() {
    var rcType = reverseChargeTypeSelect ? reverseChargeTypeSelect.value : '';
    var suggested = legalClauseSuggestionMap[rcType] || [];
    document.querySelectorAll('.dg-voucher-legal-clause-input').forEach(function (input) {
      var item = input.closest('.dg-voucher-legal-clauses__item');
      if (!item) {
        return;
      }
      var existingBadge = item.querySelector('.dg-badge--suggestion');
      var isSuggested = suggested.indexOf(input.value) !== -1 && !input.checked;
      if (isSuggested && !existingBadge) {
        var badge = document.createElement('span');
        badge.className = 'dg-badge dg-badge--pending dg-badge--suggestion';
        badge.textContent = dgScriptText('Vorschlag');
        var label = item.querySelector('.dg-voucher-legal-clause');
        if (label) {
          label.appendChild(badge);
        }
      } else if (!isSuggested && existingBadge) {
        existingBadge.remove();
      }
    });
  }

  function bindLegalClausesUi() {
    document.querySelectorAll('.dg-voucher-legal-clause-input').forEach(function (input) {
      input.addEventListener('change', function () {
        syncLegalClauseSuggestions();
        updateLegalClausesPreview();
      });
    });
    if (documentFooterInput) {
      documentFooterInput.addEventListener('input', updateLegalClausesPreview);
      documentFooterInput.addEventListener('change', updateLegalClausesPreview);
    }
  }

  function syncDocumentPositionTextsField() {
    var introWrap = document.getElementById('dg-voucher-document-texts-intro');
    var footerWrap = document.getElementById('dg-voucher-document-texts-footer');
    var show = usesIncomeItems() && usesDocumentPositionTexts();
    if (introWrap) {
      introWrap.hidden = !show;
    }
    if (footerWrap) {
      footerWrap.hidden = !show;
    }
    if (show) {
      updateLegalClausesPreview();
    }
  }

  var paymentTermsSection = document.getElementById('dg-voucher-payment-terms-section');
  var paymentTermsPreviewEl = document.getElementById('dg-voucher-payment-terms-preview');
  var paymentDueDateInput = document.getElementById('dg-voucher-payment-due-date');
  var voucherDateInput = document.getElementById('dg-voucher-date');
  var paidAtInput = document.getElementById('dg-voucher-paid-at');
  var discountManualInput = document.getElementById('dg-voucher-discount-manual');
  var discountPercentInput = form ? form.querySelector('[name="discount_percent"]') : null;
  var discountAmountInput = form ? form.querySelector('[name="discount_amount"]') : null;
  var paidAmountInput = form ? form.querySelector('[name="paid_amount"]') : null;

  function readPaymentTiersFromForm() {
    var tiers = [];
    document.querySelectorAll('#dg-voucher-payment-tiers-body tr').forEach(function (row) {
      var daysEl = row.querySelector('.dg-voucher-payment-tier-days, [name*="[days]"]');
      var percentEl = row.querySelector('.dg-voucher-payment-tier-percent, [name*="[adjustment_percent]"]');
      var labelEl = row.querySelector('[name*="[label]"]');
      if (!daysEl || !percentEl) {
        return;
      }
      tiers.push({
        days: parseInt(daysEl.value, 10) || 1,
        adjustment_percent: parseFloat(String(percentEl.value).replace(',', '.')) || 0,
        label: labelEl ? labelEl.value : '',
      });
    });
    tiers.sort(function (a, b) { return a.days - b.days; });
    return tiers;
  }

  function composePaymentTermsPreviewText(tiers, voucherDate, dueDate) {
    if (!tiers.length) {
      return '';
    }
    var lines = ['Zahlungsbedingungen:'];
    tiers.forEach(function (tier) {
      var pct = tier.adjustment_percent;
      if (pct < 0) {
        lines.push('Bei Zahlung innerhalb von ' + tier.days + ' Tagen gewähren wir ' + Math.abs(pct).toFixed(2).replace('.', ',') + ' % Skonto.');
      } else if (pct > 0) {
        lines.push('Bei Zahlung innerhalb von ' + tier.days + ' Tagen Verzugszinsen von ' + pct.toFixed(2).replace('.', ',') + ' %.');
      } else {
        lines.push('Bei Zahlung innerhalb von ' + tier.days + ' Tagen ohne Abzug.');
      }
    });
    if (dueDate) {
      var dueLabel = window.dgDateDe ? window.dgDateDe.formatValue(dueDate) : '';
      if (dueLabel) {
        lines.push('Fälligkeitsdatum: ' + dueLabel);
      }
    }
    return lines.join('\n');
  }

  function maxTierDays(tiers) {
    var max = 0;
    tiers.forEach(function (tier) {
      if (tier.days > max) {
        max = tier.days;
      }
    });
    return max;
  }

  function addDaysIso(dateStr, days) {
    if (window.dgDateDe) {
      return window.dgDateDe.addDays(dateStr, days) || dateStr;
    }
    return dateStr;
  }

  function daysBetweenDates(fromDate, toDate) {
    if (window.dgDateDe) {
      return window.dgDateDe.daysBetween(fromDate, toDate);
    }
    return 0;
  }

  function tierForPaymentDate(voucherDate, paymentDate, tiers) {
    var days = daysBetweenDates(voucherDate, paymentDate);
    var applicable = null;
    tiers.forEach(function (tier) {
      if (days <= tier.days) {
        applicable = tier;
      }
    });
    return applicable || tiers[tiers.length - 1] || null;
  }

  function updatePaymentTermsPreview() {
    if (!paymentTermsPreviewEl) {
      return;
    }
    var voucherDate = voucherDateInput ? voucherDateInput.value : '';
    var tiers = readPaymentTiersFromForm();
    if (paymentDueDateInput && voucherDate && tiers.length && !paymentDueDateInput.dataset.manualDue) {
      paymentDueDateInput.value = addDaysIso(voucherDate, maxTierDays(tiers));
    }
    var dueDate = paymentDueDateInput ? paymentDueDateInput.value : '';
    paymentTermsPreviewEl.textContent = composePaymentTermsPreviewText(tiers, voucherDate, dueDate);
  }

  function syncPaymentTermsSection() {
    if (!paymentTermsSection) {
      return;
    }
    paymentTermsSection.hidden = !(getVoucherType() === 'income' && isBookableDocumentKind());
    if (!paymentTermsSection.hidden) {
      updatePaymentTermsPreview();
    }
  }

  function suggestSettlementFromPaymentDate() {
    if (readOnly || !paidAtInput || discountManualInput && discountManualInput.value === '1') {
      return;
    }
    var voucherDate = voucherDateInput ? voucherDateInput.value : '';
    var paidAt = paidAtInput.value;
    var tiers = readPaymentTiersFromForm();
    if (!voucherDate || !paidAt || !tiers.length) {
      return;
    }
    var gross = parseFloat(String(grossInput ? grossInput.value : '').replace(',', '.')) || 0;
    if (gross <= 0 && invoiceItemsSumEl) {
      gross = parseFloat(String(invoiceItemsSumEl.textContent).replace(/\./g, '').replace(',', '.')) || 0;
    }
    if (gross <= 0) {
      return;
    }
    var tier = tierForPaymentDate(voucherDate, paidAt, tiers);
    if (!tier) {
      return;
    }
    var percent = tier.adjustment_percent;
    if (percent < 0 && discountPercentInput && discountAmountInput && paidAmountInput) {
      var discountAmount = Math.round(gross * Math.abs(percent)) / 100;
      discountPercentInput.value = String(Math.abs(percent));
      discountAmountInput.value = discountAmount.toFixed(2).replace('.', ',');
      paidAmountInput.value = (gross - discountAmount).toFixed(2).replace('.', ',');
    } else if (percent > 0 && paidAmountInput) {
      if (discountPercentInput) discountPercentInput.value = '0';
      if (discountAmountInput) discountAmountInput.value = '0,00';
      paidAmountInput.value = (gross * (1 + percent / 100)).toFixed(2).replace('.', ',');
    } else if (paidAmountInput) {
      if (discountPercentInput) discountPercentInput.value = '0';
      if (discountAmountInput) discountAmountInput.value = '0,00';
      paidAmountInput.value = gross.toFixed(2).replace('.', ',');
    }
  }

  function bindPaymentTermsUi() {
    document.querySelectorAll('#dg-voucher-payment-tiers-body input').forEach(function (field) {
      field.addEventListener('input', updatePaymentTermsPreview);
      field.addEventListener('change', updatePaymentTermsPreview);
    });
    if (voucherDateInput) {
      voucherDateInput.addEventListener('change', updatePaymentTermsPreview);
    }
    if (paymentDueDateInput) {
      paymentDueDateInput.addEventListener('change', function () {
        paymentDueDateInput.dataset.manualDue = '1';
        updatePaymentTermsPreview();
      });
    }
    if (paidAtInput) {
      paidAtInput.addEventListener('change', suggestSettlementFromPaymentDate);
    }
    [discountPercentInput, discountAmountInput].forEach(function (field) {
      if (!field) return;
      field.addEventListener('input', function () {
        if (discountManualInput) {
          discountManualInput.value = '1';
        }
      });
    });
  }

  function syncDocumentStatusField() {
    if (!documentStatusField || !documentStatusSelect) {
      return;
    }
    var isIncome = voucherTypeSupportsDocumentKind(getVoucherType());
    if (!isIncome) {
      documentStatusField.hidden = true;
      if (documentStatusSelect.tagName === 'SELECT') {
        documentStatusSelect.disabled = true;
        documentStatusSelect.innerHTML = '';
        documentStatusSelect.value = '';
      }
      return;
    }
    ensureDocumentKindForIncome();
    var kind = getDocumentKind();
    var byKind = config.documentStatusByKind || {};
    var labels = config.documentStatusLabels || {};
    var allowed = kind && byKind[kind] ? byKind[kind] : [];
    if (allowed.length === 0 && byKind.invoice) {
      allowed = byKind.invoice;
    }
    documentStatusField.hidden = allowed.length === 0;
    if (allowed.length === 0 || documentStatusSelect.tagName !== 'SELECT') {
      return;
    }
    documentStatusSelect.disabled = !!readOnly;
    var current = documentStatusSelect.value;
    documentStatusSelect.innerHTML = '';
    allowed.forEach(function (status) {
      var option = document.createElement('option');
      option.value = status;
      option.textContent = labels[status] || status;
      if (status === current) {
        option.selected = true;
      }
      documentStatusSelect.appendChild(option);
    });
    if (!documentStatusSelect.value && allowed.length > 0) {
      documentStatusSelect.value = allowed[0];
    }
  }

  function taxTypeFromRate(rate) {
    var value = parseInt(String(rate), 10);
    if (value === 7) {
      return 'ust7';
    }
    if (value === 0) {
      return 'ust0';
    }
    return 'ust19';
  }

  function taxRateFromTaxType(taxType) {
    var value = String(taxType || '').toLowerCase();
    if (value === 'ust7') {
      return 7;
    }
    if (value === 'ust0') {
      return 0;
    }
    return 19;
  }

  function parseArticlePrice(value) {
    if (value === undefined || value === null || value === '') {
      return null;
    }
    if (typeof value === 'number') {
      return isNaN(value) ? null : value;
    }
    var normalized = String(value).replace(/\./g, '').replace(',', '.').replace(/[^\d.-]/g, '');
    var num = parseFloat(normalized);
    return isNaN(num) ? null : num;
  }

  function normalizeArticlePick(item, button) {
    var fromButton = articleFromButton(button) || {};
    var fromItem = item && typeof item === 'object' ? item : {};
    var taxRate = fromItem.tax_rate;
    if (taxRate === undefined || taxRate === null || taxRate === '') {
      taxRate = fromButton.tax_rate;
    }
    taxRate = parseInt(String(taxRate), 10);
    if (isNaN(taxRate)) {
      taxRate = taxRateFromTaxType(fromItem.tax_type || fromButton.tax_type);
    }

    var priceGross = parseArticlePrice(fromItem.price_gross);
    if (priceGross === null) {
      priceGross = parseArticlePrice(fromButton.price_gross);
    }
    if (priceGross === null) {
      priceGross = 0;
    }

    return {
      id: parseInt(String(fromItem.id != null ? fromItem.id : fromButton.id || '0'), 10) || 0,
      catalog_kind: fromItem.catalog_kind || fromButton.catalog_kind || '',
      article_number: fromItem.article_number || fromButton.article_number || '',
      title: fromItem.title || fromButton.title || '',
      unit: fromItem.unit || fromButton.unit || 'Stück',
      tax_type: fromItem.tax_type || fromButton.tax_type || taxTypeFromRate(taxRate),
      tax_rate: taxRate,
      price_gross: priceGross,
      area_id: parseInt(String(fromItem.area_id != null ? fromItem.area_id : fromButton.area_id || '0'), 10) || 0,
      area_name: fromItem.area_name || fromButton.area_name || '',
      track_stock: !!(fromItem.track_stock != null ? fromItem.track_stock : fromButton.track_stock),
      available_qty: fromItem.available_qty != null ? parseFloat(String(fromItem.available_qty)) : fromButton.available_qty,
      min_stock: fromItem.min_stock != null ? parseFloat(String(fromItem.min_stock)) : fromButton.min_stock,
    };
  }

  function setTaxSelectValue(taxField, taxTypeField, taxRate, taxType) {
    if (!taxField) {
      return;
    }
    var rate = parseInt(String(taxRate), 10);
    if (isNaN(rate)) {
      rate = taxRateFromTaxType(taxType);
    }
    taxField.value = String(rate);
    if (taxField.value !== String(rate)) {
      var options = Array.prototype.slice.call(taxField.options || []);
      var match = options.find(function (option) {
        return parseInt(option.value, 10) === rate;
      });
      if (match) {
        taxField.value = match.value;
      }
    }
    if (taxTypeField) {
      taxTypeField.value = taxType || taxTypeFromRate(rate);
    }
  }

  function triggerFieldInput(field) {
    if (!field) {
      return;
    }
    field.dispatchEvent(new Event('input', { bubbles: true }));
    field.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function isInvoiceItemEmpty(row) {
    if (!row) {
      return true;
    }
    var title = ((row.querySelector('.dg-voucher-items-title') || {}).value || '').trim();
    var gross = parseAmount((row.querySelector('.dg-voucher-items-gross') || {}).value || '0');
    var unitPrice = parseAmount((row.querySelector('.dg-voucher-items-unit-price') || {}).value || '0');
    // Kundengutschrift-Vorlage „Gutschein“ ohne Betrag: keine Extra-Leerzeile erzeugen.
    if (getVoucherType() === 'credit' && title === 'Gutschein' && gross === 0 && unitPrice === 0) {
      return true;
    }
    return title === '' && gross === 0;
  }

  function applyCreditNoteItemDefaults(row, force) {
    if (!row || readOnly || getVoucherType() !== 'credit') {
      return;
    }
    var titleField = row.querySelector('.dg-voucher-items-title');
    var queryField = row.querySelector('.dg-voucher-items-article-query');
    var idField = row.querySelector('.dg-voucher-items-article-id');
    var numberField = row.querySelector('.dg-voucher-items-article-number');
    var kindField = row.querySelector('.dg-voucher-items-catalog-kind');
    var areaField = row.querySelector('.dg-voucher-items-area');
    var areaNameField = row.querySelector('.dg-voucher-items-area-name');
    var qtyField = row.querySelector('.dg-voucher-items-quantity');
    var unitField = row.querySelector('.dg-voucher-items-unit');
    var taxField = row.querySelector('.dg-voucher-items-tax');
    var taxTypeField = row.querySelector('.dg-voucher-items-tax-type');
    var currentTitle = (titleField ? titleField.value : '').trim();
    var hasAmount = parseAmount((row.querySelector('.dg-voucher-items-unit-price') || {}).value || '0') !== 0
      || parseAmount((row.querySelector('.dg-voucher-items-gross') || {}).value || '0') !== 0;
    if (!force && currentTitle !== '' && currentTitle !== 'Gutschein') {
      return;
    }
    if (!force && hasAmount && currentTitle !== '' && currentTitle !== 'Gutschein') {
      return;
    }
    if (idField) idField.value = '';
    if (numberField) numberField.value = '';
    if (kindField) kindField.value = '';
    if (titleField) titleField.value = 'Gutschein';
    if (queryField) queryField.value = 'Gutschein';
    if (areaField) areaField.value = '';
    if (areaNameField) areaNameField.value = '';
    if (qtyField) qtyField.value = '1';
    if (unitField) unitField.value = 'Stück';
    if (taxField) taxField.value = '0';
    if (taxTypeField) taxTypeField.value = taxTypeFromRate(0);
  }

  function applyCreditNoteDefaultsToItems() {
    if (!invoiceItemsBody || readOnly || getVoucherType() !== 'credit') {
      return;
    }
    var rows = invoiceItemsBody.querySelectorAll('.dg-voucher-items__row');
    if (rows.length === 0) {
      addInvoiceItemRow();
      rows = invoiceItemsBody.querySelectorAll('.dg-voucher-items__row');
    }
    if (rows.length > 0) {
      applyCreditNoteItemDefaults(rows[0], false);
      var priceField = rows[0].querySelector('.dg-voucher-items-unit-price');
      if (priceField && !String(priceField.value || '').trim()) {
        priceField.focus();
      }
    }
  }

  function hasEmptyInvoiceItem() {
    if (!invoiceItemsBody) {
      return false;
    }
    var rows = invoiceItemsBody.querySelectorAll('.dg-voucher-items__row');
    for (var i = 0; i < rows.length; i++) {
      if (isInvoiceItemEmpty(rows[i])) {
        return true;
      }
    }
    return false;
  }

  function reindexInvoiceItems() {
    if (!invoiceItemsBody) {
      return;
    }
    var fieldNames = {
      'dg-voucher-items-article-id': 'article_id',
      'dg-voucher-items-catalog-kind': 'catalog_kind',
      'dg-voucher-items-article-number': 'article_number',
      'dg-voucher-items-title': 'title',
      'dg-voucher-items-tax-type': 'tax_type',
      'dg-voucher-items-lot-id': 'lot_id',
      'dg-voucher-items-lot-code': 'lot_code',
      'dg-voucher-items-expiry': 'expiry_date',
      'dg-voucher-items-area': 'area_id',
      'dg-voucher-items-area-name': 'area_name',
      'dg-voucher-items-quantity': 'quantity',
      'dg-voucher-items-unit': 'unit',
      'dg-voucher-items-unit-price': 'unit_price_gross',
      'dg-voucher-items-tax': 'tax_rate',
      'dg-voucher-items-gross': 'gross_amount'
    };
    invoiceItemsBody.querySelectorAll('.dg-voucher-items__row').forEach(function (row, index) {
      row.setAttribute('data-item-index', String(index));
      Object.keys(fieldNames).forEach(function (cls) {
        var el = row.querySelector('.' + cls);
        if (el) {
          el.name = 'items[' + index + '][' + fieldNames[cls] + ']';
        }
      });
    });
  }
function updateInvoiceItemLineTotal(row, fromGrossField) {
    if (!row) {
      return 0;
    }
    var qtyField = row.querySelector('.dg-voucher-items-quantity');
    var priceField = row.querySelector('.dg-voucher-items-unit-price');
    var grossField = row.querySelector('.dg-voucher-items-gross');
    var qty = parseAmount(qtyField ? qtyField.value : '1');
    if (qty <= 0) {
      qty = 1;
      if (qtyField && !String(qtyField.value || '').trim()) {
        qtyField.value = '1';
      }
    }
    var unitPrice = parseAmount(priceField ? priceField.value : '0');
    var gross = Math.round(qty * unitPrice * 100) / 100;
    var articleId = (row.querySelector('.dg-voucher-items-article-id') || {}).value || '';

    // Summe manuell: Einzelpreis daraus ableiten (Kundengutschrift / freie Positionen).
    if (fromGrossField && grossField) {
      gross = parseAmount(grossField.value || '0');
      unitPrice = Math.round((gross / qty) * 100) / 100;
      if (priceField) {
        priceField.value = gross !== 0 ? formatAmount(unitPrice) : '';
      }
      if (gross !== 0) {
        grossField.value = formatAmount(gross);
      } else if (articleId) {
        grossField.value = '0,00';
      }
      return gross;
    }

    if (grossField) {
      if (gross !== 0) {
        grossField.value = formatAmount(gross);
      } else if (articleId) {
        grossField.value = '0,00';
      } else {
        grossField.value = '';
      }
    }
    return gross;
  }

  function syncInvoiceItemsSum() {
    if (!invoiceItemsBody || !invoiceItemsSumEl) {
      return 0;
    }
    var sum = 0;
    invoiceItemsBody.querySelectorAll('.dg-voucher-items__row').forEach(function (row) {
      sum += updateInvoiceItemLineTotal(row);
    });
    invoiceItemsSumEl.textContent = formatAmount(sum);
    syncGiftSum();
    return sum;
  }

  function showsGiftRedemptions() {
    return usesIncomeItems() && isBookableDocumentKind();
  }

  function syncGiftSectionVisibility() {
    if (!giftSection) {
      return;
    }
    giftSection.hidden = !showsGiftRedemptions();
  }

  function syncGiftSum() {
    if (!giftBody || !giftSumEl) {
      return 0;
    }
    var sum = 0;
    var saleSum = 0;
    giftBody.querySelectorAll('.dg-voucher-gift__row').forEach(function (row) {
      var amountField = row.querySelector('.dg-voucher-gift-amount');
      var amount = parseAmount(amountField ? amountField.value : '');
      var kindField = row.querySelector('.dg-voucher-gift-kind');
      if (kindField && kindField.value === 'sale') {
        saleSum += amount;
      } else {
        sum += amount;
      }
    });
    giftSumEl.textContent = formatAmount(sum);
    var giftSaleSumEl = document.getElementById('dg-voucher-gift-sale-sum');
    if (giftSaleSumEl) {
      giftSaleSumEl.textContent = formatAmount(saleSum);
    }
    return sum;
  }

  /** Verkauf: Bezeichnung statt Suche; Einlösung: Gutschein-Suche. */
  function applyGiftKind(row) {
    if (!row) {
      return;
    }
    var kindField = row.querySelector('.dg-voucher-gift-kind');
    var kind = kindField && kindField.value === 'sale' ? 'sale' : 'redeem';
    row.setAttribute('data-gift-kind', kind);
    var searchWrap = row.querySelector('.dg-voucher-gift-search-wrap');
    var titleField = row.querySelector('.dg-voucher-gift-title');
    var remainingField = row.querySelector('.dg-voucher-gift-remaining');
    if (searchWrap) {
      searchWrap.hidden = kind === 'sale';
    }
    if (titleField && titleField.tagName === 'INPUT' && titleField.type === 'text') {
      titleField.hidden = kind !== 'sale';
    }
    if (remainingField && kind === 'sale') {
      remainingField.value = '';
    }
  }

  function reindexGiftRows() {
    if (!giftBody) {
      return;
    }
    giftBody.querySelectorAll('.dg-voucher-gift__row').forEach(function (row, index) {
      row.setAttribute('data-gift-index', String(index));
      row.querySelectorAll('[name]').forEach(function (field) {
        var name = field.getAttribute('name') || '';
        field.setAttribute('name', name.replace(/gift_(redemptions|lines)\[\d+]/, 'gift_$1[' + index + ']'));
      });
      // Zeilen-Template (Cloud-Stil gift_lines) hat noch keine name-Attribute → setzen.
      var giftLinesMode = !!row.querySelector('.dg-voucher-gift-kind');
      var prefix = giftLinesMode ? 'gift_lines' : 'gift_redemptions';
      var fieldNames = giftLinesMode
        ? {
          'dg-voucher-gift-kind': 'line_kind',
          'dg-voucher-gift-id': 'gift_voucher_id',
          'dg-voucher-gift-code': 'gift_code',
          'dg-voucher-gift-title': 'title',
          'dg-voucher-gift-amount': 'amount'
        }
        : {
          'dg-voucher-gift-id': 'gift_voucher_id',
          'dg-voucher-gift-code': 'code',
          'dg-voucher-gift-title': 'title',
          'dg-voucher-gift-amount': 'amount_gross'
        };
      Object.keys(fieldNames).forEach(function (cls) {
        var el = row.querySelector('.' + cls);
        if (el) {
          el.name = prefix + '[' + index + '][' + fieldNames[cls] + ']';
        }
      });
    });
  }

  function bindGiftRow(row) {
    if (!row || readOnly) {
      return;
    }
    var query = row.querySelector('.dg-voucher-gift-query');
    var results = row.querySelector('.dg-voucher-gift-search-results');
    var idField = row.querySelector('.dg-voucher-gift-id');
    var codeField = row.querySelector('.dg-voucher-gift-code');
    var titleField = row.querySelector('.dg-voucher-gift-title');
    var remainingField = row.querySelector('.dg-voucher-gift-remaining');
    var amountField = row.querySelector('.dg-voucher-gift-amount');
    var removeBtn = row.querySelector('.dg-voucher-gift-remove');
    var kindField = row.querySelector('.dg-voucher-gift-kind');

    if (kindField) {
      kindField.addEventListener('change', function () {
        // Art gewechselt: Gutschein-Zuordnung zurücksetzen (Verkauf erzeugt neuen Code beim Speichern).
        if (idField) idField.value = '';
        if (codeField) codeField.value = '';
        if (titleField) titleField.value = '';
        if (query) query.value = '';
        if (remainingField) remainingField.value = '';
        applyGiftKind(row);
        syncGiftSum();
      });
      applyGiftKind(row);
    }

    function pickGift(item) {
      if (idField) idField.value = String(item.id || '');
      if (codeField) codeField.value = item.code || '';
      if (titleField) titleField.value = item.title || '';
      if (query) query.value = item.label || ((item.code || '') + (item.title ? ' — ' + item.title : ''));
      if (remainingField) remainingField.value = item.remaining_label || formatAmount(item.remaining_gross || 0);
      if (amountField && !String(amountField.value || '').trim()) {
        amountField.value = formatAmount(item.remaining_gross || 0);
      }
      if (results) {
        results.hidden = true;
        results.innerHTML = '';
      }
      syncGiftSum();
    }

    if (query && results) {
      query.addEventListener('input', function () {
        window.clearTimeout(giftSearchTimer);
        var q = query.value.trim();
        if (q.length < 1) {
          results.hidden = true;
          results.innerHTML = '';
          return;
        }
        giftSearchTimer = window.setTimeout(function () {
          var contactIdInput = document.getElementById('dg-voucher-contact-id');
          var contactId = contactIdInput ? parseInt(contactIdInput.value, 10) || 0 : 0;
          var url = '/api/voucher?action=gift_voucher_search&q=' + encodeURIComponent(q);
          if (contactId > 0) {
            url += '&contact_id=' + contactId;
          }
          fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (payload) {
              var items = (payload && payload.data && payload.data.items) || [];
              if (!items.length) {
                results.innerHTML = '<div class="dg-voucher-contact-results__empty">' + dgScriptText('Keine Gutscheine gefunden.') + '</div>';
                results.hidden = false;
                return;
              }
              results.innerHTML = items.map(function (item) {
                return (
                  '<button type="button" class="dg-voucher-contact-results__item" data-gift-id="' +
                  String(item.id || '') +
                  '"><span>' +
                  escapeHtml(item.label || item.code || '') +
                  '</span><span class="dg-voucher-contact-results__meta">' + dgScriptText('Rest ') +
                  escapeHtml(item.remaining_label || '') +
                  '</span></button>'
                );
              }).join('');
              results.hidden = false;
              results.querySelectorAll('[data-gift-id]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                  var id = parseInt(btn.getAttribute('data-gift-id') || '0', 10);
                  var item = items.find(function (x) { return parseInt(x.id, 10) === id; });
                  if (item) pickGift(item);
                });
              });
            })
            .catch(function () {
              results.innerHTML = '<div class="dg-voucher-contact-results__empty">' + dgScriptText('Suche fehlgeschlagen.') + '</div>';
              results.hidden = false;
            });
        }, 220);
      });
    }

    if (amountField) {
      amountField.addEventListener('input', syncGiftSum);
    }
    if (removeBtn) {
      removeBtn.addEventListener('click', function () {
        var rows = giftBody ? giftBody.querySelectorAll('.dg-voucher-gift__row') : [];
        if (rows.length <= 1) {
          if (idField) idField.value = '';
          if (codeField) codeField.value = '';
          if (titleField) titleField.value = '';
          if (query) query.value = '';
          if (remainingField) remainingField.value = '';
          if (amountField) amountField.value = '';
          if (kindField) {
            kindField.value = 'redeem';
            applyGiftKind(row);
          }
          syncGiftSum();
          return;
        }
        row.remove();
        reindexGiftRows();
        syncGiftSum();
      });
    }
  }

  function addGiftRow() {
    if (!giftBody || !giftRowTemplate || readOnly) {
      return;
    }
    var clone = giftRowTemplate.content.cloneNode(true);
    var row = clone.querySelector('.dg-voucher-gift__row');
    giftBody.appendChild(clone);
    if (row) {
      bindGiftRow(row);
    }
    reindexGiftRows();
  }

  function collectInvoiceItems() {
    var items = [];
    if (!invoiceItemsBody) {
      return items;
    }
    invoiceItemsBody.querySelectorAll('.dg-voucher-items__row').forEach(function (row) {
      var titleField = row.querySelector('.dg-voucher-items-title');
      var title = titleField ? titleField.value.trim() : '';
      var gross = updateInvoiceItemLineTotal(row);
      var taxField = row.querySelector('.dg-voucher-items-tax');
      var taxRate = taxField ? parseInt(taxField.value, 10) : 19;
      if (title === '' && gross === 0) {
        return;
      }
      if (!allowsSignedItemAmounts() && gross <= 0) {
        return;
      }
      items.push({
        title: title,
        gross: gross,
        taxRate: isNaN(taxRate) ? 19 : taxRate,
      });
    });
    return items;
  }

  function syncBookingFromItems() {
    if (!bookingBody || !usesIncomeItems() || readOnly) {
      return;
    }
    syncingBookingFromItems = true;
    var items = collectInvoiceItems();
    var groups = {};
    items.forEach(function (item) {
      var key = String(item.taxRate);
      if (!groups[key]) {
        groups[key] = { taxRate: item.taxRate, gross: 0, titles: [] };
      }
      groups[key].gross += item.gross;
      if (item.title) {
        groups[key].titles.push(item.title);
      }
    });

    bookingBody.innerHTML = '';
    var rates = Object.keys(groups).sort(function (a, b) {
      return parseInt(b, 10) - parseInt(a, 10);
    });
    if (rates.length === 0) {
      addBookingRow();
      syncingBookingFromItems = false;
      syncTotalsFromLines();
      return;
    }

    var pending = rates.length;
    rates.forEach(function (rateKey) {
      var group = groups[rateKey];
      var account = revenueAccounts[group.taxRate] || revenueAccounts[19] || '8410';
      // Kundengutschrift Mehrzweckgutschein: Verbindlichkeit, nicht §19-Konto 8192.
      var titles = group.titles || [];
      var isGiftTitle = titles.some(function (t) {
        return /gutschein/i.test(String(t || ''));
      });
      if (getVoucherType() === 'credit' && (parseInt(String(group.taxRate), 10) === 0 || isGiftTitle)) {
        account = giftLiabilityAccount || '1796';
      }
      addBookingRow();
      var row = bookingBody.querySelector('.dg-voucher-split__row:last-child');
      if (!row) {
        pending -= 1;
        return;
      }
      var accountField = row.querySelector('.dg-voucher-split-account');
      var queryField = row.querySelector('.dg-voucher-split-account-query');
      var grossField = row.querySelector('.dg-voucher-split-gross');
      var taxField = row.querySelector('.dg-voucher-split-tax');
      if (accountField) {
        accountField.value = account;
      }
      var knownName = account === giftLiabilityAccount ? giftLiabilityAccountName : '';
      if (queryField) {
        queryField.value = formatAccountLabel(account, knownName);
        queryField.classList.remove('dg-input--error');
      }
      if (grossField) {
        grossField.value = formatAmount(group.gross);
      }
      if (taxField) {
        taxField.value = String(group.taxRate);
      }
      fetchJson(apiUrl + '?action=account&number=' + encodeURIComponent(account) + accountLookupSuffix())
        .then(function (result) {
          if (queryField) {
            if (result.ok && result.data && result.data.success && result.data.data) {
              var acc = result.data.data;
              queryField.value = formatAccountLabel(acc.account_number, acc.name);
            } else if (!knownName) {
              queryField.value = account;
            }
            queryField.classList.remove('dg-input--error');
          }
        })
        .catch(function () {
          if (queryField && !knownName) {
            queryField.value = account;
          }
        })
        .finally(function () {
          pending -= 1;
          if (pending <= 0) {
            syncingBookingFromItems = false;
            reindexBookingRows();
            syncTotalsFromLines();
            refreshReverseChargePreview();
          }
        });
    });
    // Sofort Totals setzen (ohne auf Kontonamen-Fetch zu warten) — sonst blockiert Speichern.
    reindexBookingRows();
    syncTotalsFromLines();
  }

  function articleFromButton(button) {
    if (!button) {
      return null;
    }

    return {
      id: parseInt(button.getAttribute('data-article-id') || '0', 10) || 0,
      catalog_kind: button.getAttribute('data-catalog-kind') || '',
      article_number: button.getAttribute('data-article-number') || '',
      title: button.getAttribute('data-title') || '',
      unit: button.getAttribute('data-unit') || 'Stück',
      tax_type: button.getAttribute('data-tax-type') || 'ust19',
      tax_rate: parseInt(button.getAttribute('data-tax-rate') || '19', 10) || 19,
      price_gross: parseFloat(String(button.getAttribute('data-price-gross') || '0').replace(',', '.')) || 0,
      area_id: parseInt(button.getAttribute('data-area-id') || '0', 10) || 0,
      area_name: button.getAttribute('data-area-name') || '',
      track_stock: button.getAttribute('data-track-stock') === '1',
      available_qty: parseFloat(String(button.getAttribute('data-available-qty') || '').replace(',', '.')),
      min_stock: parseFloat(String(button.getAttribute('data-min-stock') || '').replace(',', '.')),
    };
  }

  function setInvoiceItemArticle(row, article) {
    if (!row || !article) {
      return;
    }
    var queryField = row.querySelector('.dg-voucher-items-article-query');
    var idField = row.querySelector('.dg-voucher-items-article-id');
    var kindField = row.querySelector('.dg-voucher-items-catalog-kind');
    var numberField = row.querySelector('.dg-voucher-items-article-number');
    var titleField = row.querySelector('.dg-voucher-items-title');
    var taxTypeField = row.querySelector('.dg-voucher-items-tax-type');
    var unitField = row.querySelector('.dg-voucher-items-unit');
    var priceField = row.querySelector('.dg-voucher-items-unit-price');
    var taxField = row.querySelector('.dg-voucher-items-tax');
    var areaField = row.querySelector('.dg-voucher-items-area');
    var areaNameField = row.querySelector('.dg-voucher-items-area-name');
    var label = article.article_number ? article.article_number + ' — ' + article.title : article.title;
    if (queryField) {
      queryField.value = label;
    }
    if (idField) {
      idField.value = String(article.id || '');
    }
    if (kindField) {
      kindField.value = article.catalog_kind || '';
    }
    if (numberField) {
      numberField.value = article.article_number || '';
    }
    if (titleField) {
      titleField.value = article.title || '';
    }
    if (unitField && article.unit) {
      unitField.value = article.unit;
    }
    if (priceField) {
      var price = parseArticlePrice(article.price_gross);
      if (price === null) {
        price = 0;
      }
      priceField.value = formatAmount(price);
      triggerFieldInput(priceField);
    }
    setTaxSelectValue(taxField, taxTypeField, article.tax_rate, article.tax_type);
    triggerFieldInput(taxField);
    if (areaField && article.area_id) {
      areaField.value = String(article.area_id);
    }
    if (areaNameField) {
      areaNameField.value = article.area_name || '';
    }
    var results = row.querySelector('.dg-voucher-items-search-results');
    if (results) {
      results.hidden = true;
    }
    updateStockAvailabilityHint(row, article);
    var qtyField = row.querySelector('.dg-voucher-items-quantity');
    var pickedPrice = parseArticlePrice(article.price_gross);
    if (priceField && !readOnly && (pickedPrice === null || pickedPrice <= 0)) {
      priceField.focus();
      priceField.select();
    } else if (qtyField && !readOnly) {
      qtyField.focus();
      qtyField.select();
    }
    updateInvoiceItemLineTotal(row);
    onInvoiceItemInput(row, false);
  }

  function updateStockAvailabilityHint(row, article) {
    if (!row) {
      return;
    }
    var cell = row.querySelector('.dg-voucher-items-article-cell') || row;
    var hint = cell.querySelector('.dg-voucher-stock-hint');
    if (!hint) {
      hint = document.createElement('small');
      hint.className = 'dg-voucher-stock-hint dg-muted';
      cell.appendChild(hint);
    }
    if (!article || !article.track_stock) {
      hint.hidden = true;
      hint.textContent = '';
      hint.classList.remove('dg-badge--warning');
      return;
    }
    var available = parseFloat(String(article.available_qty));
    var minStock = parseFloat(String(article.min_stock));
    if (isNaN(available)) {
      hint.hidden = true;
      return;
    }
    var unit = article.unit || 'Stück';
    var text = dgScriptText('Verfügbar:') + ' ' + String(available).replace('.', ',') + ' ' + unit;
    if (!isNaN(minStock) && minStock > 0) {
      text += ' ' + dgScriptText('· Min.') + ' ' + String(minStock).replace('.', ',') + ' ' + unit;
      if (available <= minStock) {
        hint.classList.add('dg-badge--warning');
        text += ' ' + dgScriptText('— unter Mindestbestand');
      } else {
        hint.classList.remove('dg-badge--warning');
      }
    } else {
      hint.classList.remove('dg-badge--warning');
    }
    if (available < 0) {
      hint.classList.add('dg-badge--warning');
      text += ' ' + dgScriptText('— Unterbestand');
    }
    hint.textContent = text;
    hint.hidden = false;
  }

  function renderArticleResults(container, items, row) {
    if (!container) {
      return;
    }
    if (!items || items.length === 0) {
      container.innerHTML = '<div class="dg-account-search-results__item dg-account-search-results__item--empty">' + dgScriptText('Keine Treffer') + '</div>';
      container.hidden = false;
      return;
    }
    container.innerHTML = items.map(function (item) {
      var metaParts = [item.kind_label || '', item.tax_label || '', item.price_label || ''].filter(Boolean);
      if (item.track_stock && item.available_qty != null) {
        metaParts.push(dgScriptText('Verf. ') + String(item.available_qty));
      }
      var meta = metaParts.join(' · ');
      var area = item.area_name ? ' · ' + item.area_name : '';
      return '<button type="button" class="dg-account-search-results__item dg-article-search-results__item"' +
        ' data-article-id="' + escapeHtml(String(item.id != null ? item.id : '')) + '"' +
        ' data-catalog-kind="' + escapeHtml(item.catalog_kind || '') + '"' +
        ' data-article-number="' + escapeHtml(item.article_number || '') + '"' +
        ' data-title="' + escapeHtml(item.title || '') + '"' +
        ' data-unit="' + escapeHtml(item.unit || 'Stück') + '"' +
        ' data-tax-type="' + escapeHtml(item.tax_type || 'ust19') + '"' +
        ' data-tax-rate="' + escapeHtml(item.tax_rate != null ? String(item.tax_rate) : '19') + '"' +
        ' data-price-gross="' + escapeHtml(item.price_gross != null ? String(item.price_gross) : '0') + '"' +
        ' data-area-id="' + escapeHtml(item.area_id != null ? String(item.area_id) : '0') + '"' +
        ' data-area-name="' + escapeHtml(item.area_name || '') + '"' +
        ' data-track-stock="' + (item.track_stock ? '1' : '0') + '"' +
        ' data-available-qty="' + escapeHtml(item.available_qty != null ? String(item.available_qty) : '') + '"' +
        ' data-min-stock="' + escapeHtml(item.min_stock != null ? String(item.min_stock) : '') + '">' +
        '<span class="dg-account-search-results__number">' + escapeHtml(item.article_number || '') + '</span>' +
        '<span class="dg-account-search-results__name">' + escapeHtml(item.title || '') + '</span>' +
        '<span class="dg-account-search-results__meta">' + escapeHtml(meta + area) + '</span>' +
        '</button>';
    }).join('');
    container.hidden = false;
    container.querySelectorAll('.dg-article-search-results__item').forEach(function (button, index) {
      var item = items[index] || null;
      button.addEventListener('mousedown', function (event) {
        event.preventDefault();
      });
      button.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        var picked = normalizeArticlePick(item, button);
        if (picked && (picked.title || picked.article_number || picked.id)) {
          setInvoiceItemArticle(row, picked);
        }
      });
    });
  }

  function searchArticles(query, row) {
    var container = row ? row.querySelector('.dg-voucher-items-search-results') : null;
    if (!container) {
      return;
    }
    fetchJson(apiUrl + '?action=article_search&q=' + encodeURIComponent(query))
      .then(function (result) {
        if (result.ok && result.data && result.data.success) {
          renderArticleResults(container, result.data.data.items || [], row);
        }
      })
      .catch(function () {
        container.hidden = true;
      });
  }

  function updateInvoiceItemAreaName(row) {
    if (!row) {
      return;
    }
    var areaField = row.querySelector('.dg-voucher-items-area');
    var areaNameField = row.querySelector('.dg-voucher-items-area-name');
    if (!areaField || !areaNameField) {
      return;
    }
    var selected = areaField.options[areaField.selectedIndex];
    areaNameField.value = selected ? (selected.getAttribute('data-area-name') || selected.textContent || '') : '';
  }

  function onInvoiceItemInput(row, fromGrossField) {
    if (row && fromGrossField) {
      updateInvoiceItemLineTotal(row, true);
    }
    syncInvoiceItemsSum();
    if (usesIncomeItems()) {
      syncBookingFromItems();
      applyDerivedBookingLock(true);
    }
    if (!readOnly && invoiceItemsBody && !hasEmptyInvoiceItem()) {
      addInvoiceItemRow();
    }
  }

  function applyDerivedBookingLock(locked) {
    if (!bookingBody) {
      return;
    }
    bookingBody.querySelectorAll('input, select, button').forEach(function (field) {
      if (field.classList.contains('dg-voucher-split-remove')) {
        field.disabled = !!locked;
        return;
      }
      if (field.tagName === 'SELECT') {
        field.disabled = !!locked;
      } else if (field.type === 'search' || field.type === 'text') {
        field.readOnly = !!locked;
      }
    });
  }

  function bindInvoiceItemRow(row) {
    if (!row || readOnly) {
      return;
    }
    var queryField = row.querySelector('.dg-voucher-items-article-query');
    var removeBtn = row.querySelector('.dg-voucher-items-remove');
    var areaField = row.querySelector('.dg-voucher-items-area');
    var taxField = row.querySelector('.dg-voucher-items-tax');
    var grossField = row.querySelector('.dg-voucher-items-gross');
    row.querySelectorAll('.dg-voucher-items-quantity, .dg-voucher-items-unit-price, .dg-voucher-items-unit').forEach(function (field) {
      field.addEventListener('input', function () {
        onInvoiceItemInput(row, false);
      });
    });
    if (grossField && !readOnly) {
      grossField.readOnly = false;
      grossField.removeAttribute('tabindex');
      grossField.classList.remove('dg-input--computed');
      grossField.placeholder = '0,00';
      grossField.addEventListener('input', function () {
        onInvoiceItemInput(row, true);
      });
      grossField.addEventListener('change', function () {
        onInvoiceItemInput(row, true);
      });
    }
    if (taxField) {
      taxField.addEventListener('change', function () {
        var taxTypeField = row.querySelector('.dg-voucher-items-tax-type');
        if (taxTypeField) {
          taxTypeField.value = taxTypeFromRate(taxField.value);
        }
        onInvoiceItemInput(row, false);
      });
    }
    if (areaField) {
      areaField.addEventListener('change', function () {
        updateInvoiceItemAreaName(row);
      });
    }
    if (queryField) {
      queryField.addEventListener('input', function () {
        var idField = row.querySelector('.dg-voucher-items-article-id');
        var titleField = row.querySelector('.dg-voucher-items-title');
        if (idField) {
          idField.value = '';
        }
        if (titleField && !titleField.value) {
          titleField.value = queryField.value.trim();
        }
        clearTimeout(articleSearchTimer);
        var value = queryField.value.trim();
        articleSearchTimer = setTimeout(function () {
          searchArticles(value, row);
        }, 250);
        onInvoiceItemInput(row, false);
      });
      queryField.addEventListener('focus', function () {
        searchArticles(queryField.value.trim(), row);
      });
      queryField.addEventListener('blur', function () {
        var titleField = row.querySelector('.dg-voucher-items-title');
        if (titleField && !titleField.value.trim()) {
          titleField.value = queryField.value.trim();
        }
      });
    }
    if (removeBtn) {
      removeBtn.addEventListener('click', function () {
        var rows = invoiceItemsBody.querySelectorAll('.dg-voucher-items__row');
        if (rows.length <= 1) {
          row.querySelectorAll('input, select').forEach(function (field) {
            if (field.type === 'hidden' || field.classList.contains('dg-voucher-items-gross')) {
              if (field.classList.contains('dg-voucher-items-gross')) {
                field.value = '';
              } else {
                field.value = '';
              }
            } else if (field.tagName === 'SELECT') {
              field.selectedIndex = 0;
            } else {
              field.value = field.classList.contains('dg-voucher-items-quantity') ? '1'
                : (field.classList.contains('dg-voucher-items-unit') ? 'Stück' : '');
            }
          });
          onInvoiceItemInput(row, false);
          return;
        }
        row.remove();
        reindexInvoiceItems();
        onInvoiceItemInput(null, false);
      });
    }
  }

  function addInvoiceItemRow() {
    if (!invoiceItemsBody || !invoiceItemRowTemplate || readOnly) {
      return;
    }
    var clone = invoiceItemRowTemplate.content.cloneNode(true);
    var row = clone.querySelector('.dg-voucher-items__row');
    invoiceItemsBody.appendChild(clone);
    if (row) {
      bindInvoiceItemRow(row);
    }
    reindexInvoiceItems();
  }

  function ensureTrailingInvoiceItemRow() {
    if (!invoiceItemsBody || readOnly || !usesIncomeItems()) {
      return;
    }
    if (invoiceItemsBody.querySelectorAll('.dg-voucher-items__row').length === 0) {
      addInvoiceItemRow();
      return;
    }
    if (!hasEmptyInvoiceItem()) {
      addInvoiceItemRow();
    }
  }

  function syncInvoiceItemsHint() {
    var hint = document.getElementById('dg-voucher-invoice-items-hint');
    if (!hint) {
      return;
    }
    if (getVoucherType() === 'credit') {
      hint.innerHTML = dgScriptText('Kundengutschrift: Position ist mit Gutschein vorbelegt (Menge 1, Stück, USt 0 %).') + ' '
        + dgScriptText('Bitte nur den Einzelpreis (oder die Summe) eintragen.');
      return;
    }
    hint.innerHTML = dgScriptText('Artikel und Leistungen aus dem Katalog — Buchungszeilen werden daraus automatisch erzeugt.') + ' '
      + dgScriptText('Betrag unter Einzelpreis oder direkt unter Summe eintragen.') + ' '
      + '<span class="dg-muted">' + dgScriptText('Leistungen mit') + ' <strong>IMP-*</strong> ' + dgScriptText('haben oft keinen Festpreis (0,00 €) — Summe oder Einzelpreis manuell setzen.') + '</span>';
  }

  function syncIncomeMode() {
    var income = usesIncomeItems();
    if (invoiceItemsSection) {
      invoiceItemsSection.hidden = !income;
    }
    syncInvoiceItemsHint();
    syncGiftSectionVisibility();
    syncDocumentPositionTextsField();
    var arapSection = document.getElementById('dg-voucher-arap-section');
    var showArap = supportsAccrualUi();
    if (arapSection) {
      arapSection.hidden = !showArap;
    }
    if (!showArap && arapEnabledInput) {
      arapEnabledInput.checked = false;
      syncArapUi();
    }
    if (bookingSection) {
      bookingSection.classList.toggle('dg-voucher-booking-section--derived', income);
    }
    var bookingPanel = document.getElementById('dg-voucher-booking-panel');
    if (bookingPanel) {
      bookingPanel.classList.toggle('dg-voucher-booking--derived', income);
    }
    applyDerivedBookingLock(income);
    if (income) {
      if (invoiceItemsBody && invoiceItemsBody.querySelectorAll('.dg-voucher-items__row').length === 0) {
        addInvoiceItemRow();
      }
      if (getVoucherType() === 'credit') {
        applyCreditNoteDefaultsToItems();
      } else {
        ensureTrailingInvoiceItemRow();
      }
      syncInvoiceItemsSum();
      syncBookingFromItems();
      applyDerivedBookingLock(true);
    }
    refreshReverseChargePreview();
  }

  function applyTipDefaultAccount() {
    if (!bookingBody || readOnly || getVoucherType() !== 'expense') {
      return;
    }
    var tipAccount = String(config.tipPassThroughAccount || '1590');
    var row = bookingBody.querySelector('.dg-voucher-split__row');
    if (!row) {
      addBookingRow();
      row = bookingBody.querySelector('.dg-voucher-split__row');
    }
    if (!row) {
      return;
    }
    var accountField = row.querySelector('.dg-voucher-split-account');
    var queryField = row.querySelector('.dg-voucher-split-account-query');
    if (accountField) {
      accountField.value = tipAccount;
    }
    if (queryField) {
      fetchJson(apiUrl + '?action=account&number=' + encodeURIComponent(tipAccount) + accountLookupSuffix())
        .then(function (result) {
          if (result.ok && result.data && result.data.success && result.data.data) {
            var acc = result.data.data;
            queryField.value = formatAccountLabel(acc.account_number, acc.name);
          } else {
            queryField.value = tipAccount;
          }
        })
        .catch(function () {
          queryField.value = tipAccount;
        });
    }
    debouncedPreview();
  }

  function syncPaymentStatusOptions() {
    var paymentSelect = document.getElementById('dg-voucher-payment-status');
    var paymentHint = document.getElementById('dg-voucher-payment-status-hint');
    if (!paymentSelect) {
      return;
    }
    var isExpense = getVoucherType() === 'expense' || getVoucherType() === 'expense_reduction';
    paymentSelect.querySelectorAll('option').forEach(function (opt) {
      if (opt.value === 'tip') {
        opt.hidden = !isExpense;
        opt.disabled = !isExpense;
      }
    });
    if (!isExpense && paymentSelect.value === 'tip') {
      paymentSelect.value = 'open';
      if (paymentHint) {
        paymentHint.textContent = (config.paymentStatusHints || {}).open || '';
      }
    }
  }

  function hasSelectedContact() {
    return !!(contactIdInput && parseInt(contactIdInput.value, 10) > 0);
  }

  function syncContactValidation() {
    if (readOnly) {
      return;
    }
    var searchVal = contactSearch ? contactSearch.value.trim() : '';
    var valid = hasSelectedContact();
    if (saveButton) {
      // Button bleibt klickbar — Hinweis statt stillem disabled (Tablet/Touch).
      saveButton.disabled = false;
      saveButton.title = valid
        ? ''
        : dgScriptText('Zuerst unter „Lieferant / Kontakt“ einen gespeicherten Kontakt aus der Liste wählen.');
      saveButton.classList.toggle('dg-button--needs-contact', !valid);
    }
    if (contactSearch) {
      contactSearch.classList.toggle('dg-input--error', !valid && searchVal !== '');
      contactSearch.setAttribute('aria-invalid', valid ? 'false' : 'true');
    }
    if (contactHint) {
      if (valid) {
        contactHint.textContent = dgScriptText('Kontakt aus dem CRM verknüpft.');
        contactHint.classList.remove('dg-field-hint--error');
      } else if (searchVal !== '') {
        contactHint.textContent = dgScriptText('Kein gültiger Kontakt — bitte einen Vorschlag aus der Liste wählen oder zuerst unter Kontakte anlegen.');
        contactHint.classList.add('dg-field-hint--error');
      } else {
        contactHint.textContent = dgScriptText('Pflicht: einen gespeicherten Kontakt aus der Liste wählen (Tippen und Eintrag anklicken).');
        contactHint.classList.add('dg-field-hint--error');
      }
    }
    var saveHint = document.getElementById('dg-voucher-save-hint');
    if (saveHint) {
      saveHint.hidden = valid;
    }
  }

  function ensureInvoiceItemTitlesFromQuery() {
    if (!invoiceItemsBody) {
      return;
    }
    invoiceItemsBody.querySelectorAll('.dg-voucher-items__row').forEach(function (row) {
      var titleField = row.querySelector('.dg-voucher-items-title');
      var queryField = row.querySelector('.dg-voucher-items-article-query');
      if (!titleField || !queryField) {
        return;
      }
      if (titleField.value.trim() === '' && queryField.value.trim() !== '') {
        titleField.value = queryField.value.trim();
      }
    });
  }

  function ensureGrossBeforeSubmit() {
    if (!grossInput) {
      return;
    }
    ensureInvoiceItemTitlesFromQuery();
    if (usesIncomeItems()) {
      syncBookingFromItems();
    } else {
      syncTotalsFromLines();
    }
    if (!String(grossInput.value || '').trim()) {
      var itemsSum = syncInvoiceItemsSum();
      if (itemsSum > 0) {
        grossInput.value = formatAmount(itemsSum);
      }
    }
  }

  function showSaveBlocked(message, focusEl) {
    var banner = document.getElementById('dg-voucher-save-error');
    if (!banner) {
      banner = document.createElement('div');
      banner.id = 'dg-voucher-save-error';
      banner.className = 'dg-flash dg-flash--error';
      banner.setAttribute('role', 'alert');
      var actions = document.querySelector('#dg-voucher-form .dg-form-actions')
        || (form && form.querySelector('.dg-form-actions'));
      if (actions && actions.parentNode) {
        actions.parentNode.insertBefore(banner, actions);
      } else if (form) {
        form.appendChild(banner);
      } else {
        document.body.insertBefore(banner, document.body.firstChild);
      }
    }
    banner.hidden = false;
    banner.textContent = message;
    if (focusEl && typeof focusEl.scrollIntoView === 'function') {
      focusEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    if (focusEl && typeof focusEl.focus === 'function') {
      try {
        focusEl.focus({ preventScroll: true });
      } catch (e) {
        focusEl.focus();
      }
    }
  }

  function parseAmount(value) {
    if (typeof value !== 'string') {
      value = String(value || '');
    }
    var normalized = value.replace(/\./g, '').replace(',', '.').replace(/[^\d.-]/g, '');
    var num = parseFloat(normalized);
    return isNaN(num) ? 0 : num;
  }

  function formatAmount(num) {
    return num.toFixed(2).replace('.', ',');
  }

  function escapeHtml(text) {
    var div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }

  function debounce(fn, delay) {
    return function () {
      var args = arguments;
      var ctx = this;
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(function () {
        fn.apply(ctx, args);
      }, delay);
    };
  }

  function fetchJson(url) {
    return fetch(url, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    }).then(function (response) {
      return response.text().then(function (text) {
        var data = null;
        if (text) {
          try {
            data = JSON.parse(text);
          } catch (e) {
            throw new Error(dgScriptText('Ungültige Server-Antwort.'));
          }
        }
        return { ok: response.ok, data: data };
      });
    });
  }

  function isLineEmpty(row) {
    if (!row) {
      return true;
    }
    var accountField = row.querySelector('.dg-voucher-split-account');
    var grossField = row.querySelector('.dg-voucher-split-gross');
    var account = (accountField && accountField.value || '').replace(/\D/g, '');
    var gross = grossField ? parseAmount(grossField.value) : 0;
    return account === '' && gross <= 0;
  }

  function hasEmptyLine() {
    if (!bookingBody) {
      return false;
    }
    var rows = bookingBody.querySelectorAll('.dg-voucher-split__row');
    for (var i = 0; i < rows.length; i++) {
      if (isLineEmpty(rows[i])) {
        return true;
      }
    }
    return false;
  }

  function ensureTrailingEmptyRow() {
    if (!bookingBody || readOnly || usesIncomeItems() || syncingBookingFromItems) {
      return;
    }
    var rows = bookingBody.querySelectorAll('.dg-voucher-split__row');
    if (rows.length === 0) {
      addBookingRow();
      return;
    }
    if (!hasEmptyLine()) {
      addBookingRow();
    }
  }

  function getReverseChargeType() {
    return reverseChargeTypeSelect ? reverseChargeTypeSelect.value : '';
  }

  function getReverseChargeTypeConfig() {
    var type = getReverseChargeType();
    if (!type || !rcConfig.types) {
      return null;
    }
    return rcConfig.types[type] || null;
  }

  function isReverseCharge() {
    return getReverseChargeType() !== '';
  }

  function collectBookingLines() {
    var lines = [];
    if (!bookingBody) {
      return lines;
    }
    bookingBody.querySelectorAll('.dg-voucher-split__row').forEach(function (row) {
      if (isLineEmpty(row)) {
        return;
      }
      var accountField = row.querySelector('.dg-voucher-split-account');
      var grossField = row.querySelector('.dg-voucher-split-gross');
      var taxField = row.querySelector('select[name*="[tax_rate]"], .dg-voucher-split-tax');
      lines.push({
        account_number: (accountField && accountField.value || '').replace(/\D/g, ''),
        gross_amount: grossField ? grossField.value : '',
        tax_rate: taxField ? taxField.value : '19',
      });
    });
    return lines;
  }

  function applyLineTaxRateOptions() {
    if (!bookingBody) {
      return;
    }
    var typeCfg = getReverseChargeTypeConfig();
    var allowed = typeCfg ? typeCfg.allowedTaxRates : [0, 7, 19];
    var defaultRate = typeCfg ? String(typeCfg.defaultTaxRate || 19) : '19';
    bookingBody.querySelectorAll('.dg-voucher-split-tax, select[name*="[tax_rate]"]').forEach(function (taxField) {
      var current = parseInt(taxField.value, 10);
      taxField.innerHTML = allowed.map(function (rate) {
        return '<option value="' + rate + '">' + rate + ' %</option>';
      }).join('');
      taxField.value = allowed.indexOf(current) >= 0 ? String(current) : defaultRate;
    });
  }

  function renderReverseChargePreview(data) {
    var lineKinds = rcConfig.lineKinds || {};
    if (rcPostingsBody) {
      var rows = (data && data.lines) || [];
      if (rows.length === 0) {
        rcPostingsBody.innerHTML = '<tr><td colspan="5" class="dg-table__empty">' + dgScriptText('Noch keine Buchungszeilen erfasst.') + '</td></tr>';
      } else {
        rcPostingsBody.innerHTML = rows.map(function (line) {
          var side = line.posting_side === 'credit' ? 'H' : 'S';
          var kind = lineKinds[line.line_kind] || '';
          var label = line.account_name || line.description || kind;
          return (
            '<tr>' +
              '<td>' + escapeHtml(side) + '</td>' +
              '<td>' + escapeHtml(line.account_number || '') + '</td>' +
              '<td>' + escapeHtml(label) + '</td>' +
              '<td class="dg-table__num">' + escapeHtml(line.gross_amount || '0,00') + ' €</td>' +
              '<td>' + escapeHtml(line.ustva_kz || '') + '</td>' +
            '</tr>'
          );
        }).join('');
      }
    }
    if (rcUstvaBody) {
      var positions = (data && data.ustva_positions) || [];
      if (positions.length === 0) {
        rcUstvaBody.innerHTML = '<tr><td colspan="3" class="dg-table__empty">—</td></tr>';
      } else {
        rcUstvaBody.innerHTML = positions.map(function (pos) {
          return (
            '<tr>' +
              '<td>' + escapeHtml(pos.kz || '') + '</td>' +
              '<td class="dg-table__num">' + (pos.net > 0 ? escapeHtml(formatAmount(pos.net)) + ' €' : '—') + '</td>' +
              '<td class="dg-table__num">' + (pos.tax > 0 ? escapeHtml(formatAmount(pos.tax)) + ' €' : '—') + '</td>' +
            '</tr>'
          );
        }).join('');
      }
    }
  }

  function refreshReverseChargePreview() {
    var type = getReverseChargeType();
    var bookable = isBookableDocumentKind();
    var rcField = document.getElementById('dg-voucher-reverse-charge-field');
    var nonBookableHint = document.getElementById('dg-voucher-nonbookable-tax-hint');
    if (rcField) {
      rcField.hidden = !bookable;
    }
    if (nonBookableHint) {
      nonBookableHint.hidden = bookable;
    }
    if (reverseChargeTypeSelect) {
      reverseChargeTypeSelect.disabled = !!readOnly || !bookable;
      if (!bookable) {
        reverseChargeTypeSelect.value = '';
      }
    }
    if (!bookable || !type) {
      if (rcPanels) {
        rcPanels.hidden = true;
      }
      renderReverseChargePreview(null);
      return;
    }
    if (rcPanels) {
      rcPanels.hidden = false;
    }
    fetch(apiUrl + '?action=reverse_charge_preview', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({
        type: type,
        lines: collectBookingLines(),
      }),
    }).then(function (response) {
      return response.text().then(function (text) {
        var payload = null;
        if (text) {
          payload = JSON.parse(text);
        }
        if (response.ok && payload && payload.success) {
          renderReverseChargePreview(payload.data);
        }
      });
    }).catch(function () {
      renderReverseChargePreview(null);
    });
  }

  var debouncedPreview = function () {
    clearTimeout(previewTimer);
    previewTimer = setTimeout(refreshReverseChargePreview, 300);
  };

  function syncReverseChargeUi() {
    var reverse = isReverseCharge();
    var typeCfg = getReverseChargeTypeConfig();
    if (taxKeyInput) {
      taxKeyInput.value = reverse ? (rcConfig.taxKey || '94') : '';
    }
    if (bookingAmountHeader) {
      bookingAmountHeader.textContent = reverse ? dgScriptText('Betrag netto') : dgScriptText('Brutto');
    }
    if (reverseChargeHint) {
      reverseChargeHint.textContent = typeCfg
        ? (typeCfg.hint || '')
        : dgScriptText('Bei EU-/Drittlandsleistungen oder Bauleistungen mit Steuerschuldnerschaft des Leistungsempfängers wählen.');
    }
    if (grossHint) {
      grossHint.textContent = reverse
        ? dgScriptText('Summe der Rechnungsbeträge (netto, wie auf der Lieferantenrechnung).')
        : dgScriptText('Wird aus den Buchungszeilen berechnet.');
    }
    if (netHint) {
      netHint.textContent = reverse
        ? dgScriptText('Bei §13b entspricht der Nettobetrag der Summe der Zeilenbeträge.')
        : dgScriptText('Wird aus den Buchungszeilen berechnet.');
    }
    if (taxHint) {
      taxHint.textContent = reverse
        ? dgScriptText('Bei §13b: geschuldete Umsatzsteuer je Satz (Vorsteuer verrechnet sich).')
        : dgScriptText('Enthaltene Umsatzsteuer je Steuersatz aus den Buchungszeilen.');
    }
    applyLineTaxRateOptions();
  }

  function calcLineAmounts(gross, rate) {
    if (isReverseCharge()) {
      var net = gross;
      var tax = rate > 0 ? Math.round(gross * rate / 100 * 100) / 100 : 0;
      return { net: net, tax: tax };
    }
    if (rate > 0) {
      var netInclusive = Math.round((gross / (1 + rate / 100)) * 100) / 100;
      return {
        net: netInclusive,
        tax: Math.round((gross - netInclusive) * 100) / 100,
      };
    }
    return { net: gross, tax: 0 };
  }

  function syncTotalsFromLines() {
    if (!bookingBody || !grossInput) {
      return;
    }
    var grossSum = 0;
    var netSum = 0;
    var taxSum = 0;
    var taxByRate = { 0: 0, 7: 0, 19: 0 };
    bookingBody.querySelectorAll('.dg-voucher-split__row').forEach(function (row) {
      var grossField = row.querySelector('.dg-voucher-split-gross');
      var taxField = row.querySelector('select[name*="[tax_rate]"], .dg-voucher-split-tax');
      var gross = grossField ? parseAmount(grossField.value) : 0;
      if (gross <= 0) {
        return;
      }
      var rate = taxField ? parseInt(taxField.value, 10) || 0 : 0;
      if (!Object.prototype.hasOwnProperty.call(taxByRate, rate)) {
        rate = 19;
      }
      var amounts = calcLineAmounts(gross, rate);
      grossSum += gross;
      netSum += amounts.net;
      taxSum += amounts.tax;
      taxByRate[rate] += amounts.tax;
    });
    grossInput.value = grossSum > 0 ? formatAmount(grossSum) : '';
    if (netInput) {
      netInput.value = grossSum > 0 ? formatAmount(netSum) : '';
    }
    [0, 7, 19].forEach(function (rate) {
      var el = taxRateEls[rate];
      if (!el) {
        return;
      }
      if (grossSum <= 0) {
        el.textContent = '—';
        return;
      }
      el.textContent = formatAmount(taxByRate[rate] || 0) + ' €';
    });
    if (taxTotalEl) {
      taxTotalEl.textContent = grossSum > 0 ? formatAmount(taxSum) + ' €' : '—';
    }
    if (bookingSumEl) {
      bookingSumEl.textContent = formatAmount(grossSum);
    }
    refreshArapPreview();
  }

  var arapEnabledInput = document.getElementById('dg-voucher-arap-enabled');
  var arapFieldsPanel = document.getElementById('dg-voucher-arap-fields');
  var arapCurrentInput = document.getElementById('dg-voucher-arap-current-percent');
  var arapNextInput = document.getElementById('dg-voucher-arap-next-percent');
  var arapPreviewBody = document.getElementById('dg-voucher-arap-preview-body');
  var arapCurrentLabel = document.getElementById('dg-voucher-arap-current-label');
  var arapNextLabel = document.getElementById('dg-voucher-arap-next-label');
  var arapHint = document.getElementById('dg-voucher-arap-hint');
  var deliveryDateInput = document.getElementById('dg-voucher-delivery-date');
  var deliveryDateMeta = document.getElementById('dg-voucher-delivery-date-meta');
  var accrualConfig = config.accrual || {};
  var offerValidDays = parseInt(String(config.offerValidDays || (deliveryDateMeta && deliveryDateMeta.getAttribute('data-offer-valid-days')) || '14'), 10);
  if (isNaN(offerValidDays) || offerValidDays < 1) {
    offerValidDays = 14;
  }

  function addDaysYmd(ymd, days) {
    if (window.dgDateDe) {
      return window.dgDateDe.addDays(ymd, days);
    }
    return '';
  }

  function syncOfferValidUntil(force) {
    if (!deliveryDateInput || !voucherDateInput || readOnly) {
      return;
    }
    if (getDocumentKind() !== 'offer') {
      if (deliveryDateMeta) {
        deliveryDateMeta.removeAttribute('data-offer-valid-auto');
      }
      return;
    }
    var base = voucherDateInput.value || '';
    var current = deliveryDateInput.value || '';
    var isAuto = deliveryDateMeta && deliveryDateMeta.getAttribute('data-offer-valid-auto') === '1';
    // force nur leeren/gleichen Wert füllen — manuell gesetztes Datum nie überschreiben
    if (isAuto || current === '' || current === base) {
      var next = addDaysYmd(base, offerValidDays);
      if (next) {
        deliveryDateInput.value = next;
        if (deliveryDateMeta) {
          deliveryDateMeta.setAttribute('data-offer-valid-auto', '1');
        }
      }
    }
  }

  if (deliveryDateInput) {
    deliveryDateInput.addEventListener('change', function () {
      if (deliveryDateMeta) {
        deliveryDateMeta.removeAttribute('data-offer-valid-auto');
      }
    });
  }
  if (voucherDateInput) {
    voucherDateInput.addEventListener('change', function () {
      syncOfferValidUntil(false);
    });
  }

  // Beim Laden gespeicherte Verteilung merken (nur wenn ARAP bereits aktiv war).
  // Daran erkennen wir, dass eine Neuberechnung eine bestehende Verteilung
  // überschreiben würde – dann fragen wir vorher nach.
  var arapSavedCurrent = null;
  if (arapEnabledInput && arapEnabledInput.checked && arapCurrentInput) {
    var arapSavedInit = parseInt(arapCurrentInput.value, 10);
    if (!isNaN(arapSavedInit)) {
      arapSavedCurrent = arapSavedInit;
    }
  }

  function fiscalYearFromDate(value) {
    if (!value) {
      return new Date().getFullYear();
    }
    var parsed = window.dgDateDe ? window.dgDateDe.parse(value) : null;
    if (parsed && parsed.y > 1900) {
      return parsed.y;
    }
    return new Date().getFullYear();
  }

  function accrualAccountForType(voucherType) {
    var accounts = accrualConfig.accounts || { active: '0980', passive: '0990' };
    return incomeVoucherTypes.indexOf(voucherType) !== -1 ? accounts.passive : accounts.active;
  }

  function syncArapYearLabels() {
    var year = fiscalYearFromDate(voucherDateInput ? voucherDateInput.value : '');
    if (arapCurrentLabel) {
      arapCurrentLabel.textContent = String(year) + ' *';
    }
    if (arapNextLabel) {
      arapNextLabel.textContent = String(year + 1);
    }
  }

  function syncArapNextPercent() {
    if (!arapCurrentInput || !arapNextInput) {
      return;
    }
    var current = parseInt(arapCurrentInput.value, 10);
    if (isNaN(current)) {
      current = 100;
    }
    current = Math.max(0, Math.min(100, current));
    arapCurrentInput.value = String(current);
    arapNextInput.value = String(100 - current);
  }

  // Für die ARAP-Verteilung maßgebliches Datum: bevorzugt das Lieferdatum,
  // ersatzweise das Belegdatum.
  function arapBaseDate() {
    if (deliveryDateInput && deliveryDateInput.value) {
      return deliveryDateInput.value;
    }
    return voucherDateInput ? voucherDateInput.value : '';
  }

  // Anteil des aktuellen Jahres: Resttage vom Basisdatum bis Jahresende,
  // geteilt durch die Tage im Jahr, kaufmännisch nach oben gerundet.
  function computeArapCurrentPercent() {
    var raw = arapBaseDate();
    if (!raw) {
      return null;
    }
    var parsed = window.dgDateDe ? window.dgDateDe.parse(raw) : null;
    if (!parsed) {
      return null;
    }
    var year = parsed.y;
    var month = parsed.m;
    var day = parsed.d;
    var base = new Date(year, month - 1, day);
    var endOfYear = new Date(year, 11, 31);
    var msPerDay = 86400000;
    var daysRemaining = Math.round((endOfYear.getTime() - base.getTime()) / msPerDay);
    if (daysRemaining < 0) {
      daysRemaining = 0;
    }
    var isLeap = (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0;
    var daysInYear = isLeap ? 366 : 365;
    var percent = Math.ceil((daysRemaining / daysInYear) * 100);
    return Math.max(0, Math.min(100, percent));
  }

  // Schlägt die Verteilung automatisch anhand des Lieferdatums vor.
  function proposeArapDistribution() {
    var percent = computeArapCurrentPercent();
    if (percent === null || !arapCurrentInput) {
      return;
    }
    // Für eine echte Abgrenzung muss ein Anteil fürs Folgejahr übrig bleiben.
    if (percent >= 100) {
      percent = 99;
    }
    arapCurrentInput.value = String(percent);
    syncArapNextPercent();
  }

  // Gibt es eine gespeicherte Verteilung, die eine Neuberechnung überschreiben würde?
  function hasStoredArapDistribution() {
    return arapSavedCurrent !== null;
  }

  // Popup mit Hinweis und zwei Optionen: beibehalten oder neu berechnen.
  function showArapRecalcDialog(message, onRecalc, onKeep) {
    var modal = document.createElement('div');
    modal.className = 'dg-modal dg-arap-recalc-modal';
    modal.innerHTML =
      '<div class="dg-modal__backdrop" data-arap-keep></div>' +
      '<div class="dg-modal__dialog" role="dialog" aria-modal="true" aria-label="' + dgScriptText('Rechnungsabgrenzung') + '" ' +
        'style="width:min(520px,calc(100vw - 32px));grid-template-rows:auto auto auto;">' +
        '<div class="dg-modal__head">' +
          '<strong>' + dgScriptText('Rechnungsabgrenzung (ARAP)') + '</strong>' +
          '<button type="button" class="dg-modal__close" data-arap-keep aria-label="' + dgScriptText('Schließen') + '">&times;</button>' +
        '</div>' +
        '<div style="padding:16px;line-height:1.5;">' + escapeHtml(message) + '</div>' +
        '<div class="dg-modal__foot">' +
          '<button type="button" class="dg-button" data-arap-keep>' + dgScriptText('Alte Verteilung beibehalten') + '</button>' +
          '<button type="button" class="dg-button dg-button--primary" data-arap-recalc>' + dgScriptText('Verteilung neu berechnen') + '</button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(modal);

    function close() {
      if (modal.parentNode) {
        modal.parentNode.removeChild(modal);
      }
      document.removeEventListener('keydown', onKey);
    }
    function keep() {
      close();
      if (typeof onKeep === 'function') {
        onKeep();
      }
    }
    function recalc() {
      close();
      if (typeof onRecalc === 'function') {
        onRecalc();
      }
    }
    function onKey(event) {
      if (event.key === 'Escape') {
        keep();
      }
    }

    modal.querySelectorAll('[data-arap-keep]').forEach(function (el) {
      el.addEventListener('click', keep);
    });
    var recalcBtn = modal.querySelector('[data-arap-recalc]');
    if (recalcBtn) {
      recalcBtn.addEventListener('click', recalc);
      recalcBtn.focus();
    }
    document.addEventListener('keydown', onKey);
  }

  function collectBookingLinesForPreview() {
    var lines = [];
    if (!bookingBody) {
      return lines;
    }
    bookingBody.querySelectorAll('.dg-voucher-split__row').forEach(function (row) {
      var accountField = row.querySelector('.dg-voucher-split-account');
      var queryField = row.querySelector('.dg-voucher-split-account-query');
      var grossField = row.querySelector('.dg-voucher-split-gross');
      var taxField = row.querySelector('select[name*="[tax_rate]"], .dg-voucher-split-tax');
      var account = accountField ? (accountField.value || '').replace(/\D/g, '') : '';
      var gross = grossField ? parseAmount(grossField.value) : 0;
      if (account === '' || gross <= 0) {
        return;
      }
      var rate = taxField ? parseInt(taxField.value, 10) || 19 : 19;
      var label = queryField ? queryField.value : account;
      var name = label.indexOf(' — ') >= 0 ? label.split(' — ').slice(1).join(' — ') : '';
      lines.push({
        account_number: account,
        account_name: name,
        gross_amount: gross,
        tax_rate: rate,
      });
    });
    return lines;
  }

  function refreshArapPreview() {
    if (!arapPreviewBody || readOnly) {
      return;
    }
    if (!arapEnabledInput || !arapEnabledInput.checked) {
      return;
    }
    syncArapNextPercent();
    var currentPercent = arapCurrentInput ? parseInt(arapCurrentInput.value, 10) || 0 : 0;
    var nextPercent = 100 - currentPercent;
    if (nextPercent < 1) {
      arapPreviewBody.innerHTML = '<tr><td colspan="4" class="dg-muted">' + dgScriptText('Für die Abgrenzung muss ein Anteil fürs Folgejahr übrig bleiben (max. 99 % im aktuellen Jahr).') + '</td></tr>';
      return;
    }
    var lines = collectBookingLinesForPreview();
    if (lines.length === 0) {
      arapPreviewBody.innerHTML = '<tr><td colspan="4" class="dg-muted">' + dgScriptText('Buchungszeilen erfassen, dann erscheint die Verteilung.') + '</td></tr>';
      return;
    }
    var year = fiscalYearFromDate(voucherDateInput ? voucherDateInput.value : '');
    var nextYear = year + 1;
    var accrualAccount = accrualAccountForType(getVoucherType());
    var rowsHtml = [];
    lines.forEach(function (line) {
      var currentGross = Math.round(line.gross_amount * currentPercent) / 100;
      var nextGross = Math.round((line.gross_amount - currentGross) * 100) / 100;
      rowsHtml.push(
        '<tr>' +
          '<td>' + escapeHtml(currentPercent + ' % ' + year) + '</td>' +
          '<td>' + escapeHtml(line.account_number) + '</td>' +
          '<td>' + escapeHtml(line.account_name || '—') + '</td>' +
          '<td class="dg-table__num">' + escapeHtml(formatAmount(currentGross)) + ' €</td>' +
        '</tr>'
      );
      if (nextGross > 0) {
        rowsHtml.push(
          '<tr>' +
            '<td>' + escapeHtml(nextPercent + ' % ' + nextYear) + '</td>' +
            '<td>' + escapeHtml(accrualAccount) + '</td>' +
            '<td>' + escapeHtml(incomeVoucherTypes.indexOf(getVoucherType()) !== -1 ? dgScriptText('Passive Rechnungsabgrenzung (PRAP)') : dgScriptText('Aktive Rechnungsabgrenzung (ARAP)')) + '</td>' +
            '<td class="dg-table__num">' + escapeHtml(formatAmount(nextGross)) + ' €</td>' +
          '</tr>'
        );
      }
    });
    arapPreviewBody.innerHTML = rowsHtml.join('');
  }

  function syncArapUi() {
    var reverseChargeActive = getReverseChargeType() !== '';
    if (arapEnabledInput) {
      arapEnabledInput.disabled = reverseChargeActive;
      if (reverseChargeActive) {
        arapEnabledInput.checked = false;
      }
    }
    if (arapFieldsPanel) {
      arapFieldsPanel.hidden = !arapEnabledInput || !arapEnabledInput.checked;
    }
    syncArapYearLabels();
    refreshArapPreview();
  }

  function onArapChange() {
    // Beim Aktivieren automatisch eine Verteilung nach Lieferdatum vorschlagen.
    if (arapEnabledInput && arapEnabledInput.checked) {
      if (hasStoredArapDistribution()) {
        syncArapUi();
        showArapRecalcDialog(
          dgScriptText('Für diesen Beleg ist bereits eine ARAP-Verteilung gespeichert. Möchten Sie die gespeicherte Verteilung beibehalten oder anhand des Lieferdatums neu berechnen?'),
          function () { proposeArapDistribution(); refreshArapPreview(); },
          function () { refreshArapPreview(); }
        );
        return;
      }
      proposeArapDistribution();
    }
    syncArapUi();
  }

  function onArapDateChange() {
    syncArapYearLabels();
    if (arapEnabledInput && arapEnabledInput.checked) {
      if (hasStoredArapDistribution()) {
        showArapRecalcDialog(
          dgScriptText('Das Datum wurde geändert. Möchten Sie die gespeicherte ARAP-Verteilung beibehalten oder anhand des neuen Lieferdatums neu berechnen?'),
          function () { proposeArapDistribution(); refreshArapPreview(); },
          function () { refreshArapPreview(); }
        );
        return;
      }
      proposeArapDistribution();
    }
    refreshArapPreview();
  }

  function onArapPercentChange() {
    syncArapNextPercent();
    refreshArapPreview();
  }

  function onBookingInput() {
    if (usesIncomeItems() || syncingBookingFromItems) {
      return;
    }
    ensureTrailingEmptyRow();
    syncTotalsFromLines();
    debouncedPreview();
  }

  function onReverseChargeChange() {
    syncReverseChargeUi();
    syncArapUi();
    syncTotalsFromLines();
    refreshReverseChargePreview();
    syncLegalClauseSuggestions();
  }

  function voucherTypeQuery() {
    var type = getVoucherType();
    return type ? '&voucher_type=' + encodeURIComponent(type) : '';
  }

  function revalidateBookingAccounts() {
    if (!bookingBody || readOnly) {
      return;
    }
    bookingBody.querySelectorAll('.dg-voucher-split__row').forEach(function (row) {
      var accountField = row.querySelector('.dg-voucher-split-account');
      var queryField = row.querySelector('.dg-voucher-split-account-query');
      if (!accountField || !queryField) {
        return;
      }
      var number = (accountField.value || '').replace(/\D/g, '');
      if (number === '') {
        return;
      }
      fetchJson(apiUrl + '?action=account&number=' + encodeURIComponent(number) + accountLookupSuffix())
        .then(function (result) {
          if (result.ok && result.data && result.data.success && result.data.data) {
            var acc = result.data.data;
            queryField.value = formatAccountLabel(acc.account_number, acc.name);
            queryField.classList.remove('dg-input--error');
            applyAccountTaxRate(row, acc.suggested_tax_rate);
            return;
          }
          accountField.value = '';
          queryField.value = '';
          queryField.classList.add('dg-input--error');
          onBookingInput();
        })
        .catch(function () {
          accountField.value = '';
          queryField.value = '';
          queryField.classList.add('dg-input--error');
          onBookingInput();
        });
    });
  }

  function accountQuerySuffix(taxRate) {
    var suffix = voucherTypeQuery();
    if (taxRate !== undefined && taxRate !== null && taxRate !== '') {
      suffix += '&tax_rate=' + encodeURIComponent(String(taxRate));
    }
    return suffix;
  }

  function accountLookupSuffix() {
    return voucherTypeQuery();
  }

  function rowTaxRate(row) {
    if (!row) {
      return '';
    }
    var taxField = row.querySelector('select[name*="[tax_rate]"], .dg-voucher-split-tax');
    return taxField ? taxField.value : '';
  }

  function applyAccountTaxRate(row, taxRate) {
    if (!row || taxRate === undefined || taxRate === null || taxRate === '') {
      return;
    }
    var taxField = row.querySelector('select[name*="[tax_rate]"], .dg-voucher-split-tax');
    if (!taxField) {
      return;
    }
    var rate = String(taxRate);
    if (taxField.querySelector('option[value="' + rate + '"]')) {
      taxField.value = rate;
    }
  }

  function setRowAccount(row, number, name, taxRate) {
    if (!row) {
      return;
    }
    var accountField = row.querySelector('.dg-voucher-split-account');
    var queryField = row.querySelector('.dg-voucher-split-account-query');
    if (accountField) {
      accountField.value = number;
    }
    if (queryField) {
      queryField.value = formatAccountLabel(number, name);
      queryField.classList.remove('dg-input--error');
    }
    applyAccountTaxRate(row, taxRate);
    onBookingInput();
  }

  function formatAccountLabel(number, name) {
    if (!number) {
      return '';
    }
    return name ? String(number) + ' — ' + String(name) : String(number);
  }

  function lookupAccount(number, hintEl) {
    if (!number || number.length < 3) {
      return;
    }
    fetchJson(apiUrl + '?action=account&number=' + encodeURIComponent(number))
      .then(function (result) {
        if (!hintEl) {
          return;
        }
        if (result.ok && result.data && result.data.success && result.data.data) {
          var acc = result.data.data;
          var baseHint = hintEl.getAttribute('data-base-hint') || '';
          hintEl.textContent = baseHint ? baseHint + ' — ' + acc.name : acc.name;
          hintEl.classList.remove('dg-field-hint--error');
        } else {
          hintEl.classList.add('dg-field-hint--error');
        }
      })
      .catch(function () {
        if (hintEl) {
          hintEl.classList.add('dg-field-hint--error');
        }
      });
  }

  function renderAccountResults(container, items, onPick) {
    if (!container) {
      return;
    }
    if (!items || items.length === 0) {
      container.hidden = true;
      container.innerHTML = '';
      return;
    }
    container.hidden = false;
    container.innerHTML = items.map(function (item) {
      return (
        '<button type="button" class="dg-account-search-results__item" data-number="' + escapeHtml(item.account_number) + '" data-name="' + escapeHtml(item.name) + '" data-tax-rate="' + escapeHtml(item.suggested_tax_rate != null ? String(item.suggested_tax_rate) : '') + '">' +
          '<span class="dg-account-search-results__number">' + escapeHtml(item.account_number) + '</span>' +
          '<span class="dg-account-search-results__name">' + escapeHtml(item.name) + '</span>' +
        '</button>'
      );
    }).join('');
    container.querySelectorAll('.dg-account-search-results__item').forEach(function (btn) {
      btn.addEventListener('click', function () {
        onPick(
          btn.getAttribute('data-number') || '',
          btn.getAttribute('data-name') || '',
          btn.getAttribute('data-tax-rate') || ''
        );
        container.hidden = true;
        container.innerHTML = '';
      });
    });
  }

  function searchAccounts(query, container, onPick, taxRate) {
    if (!container || query.length < 2) {
      renderAccountResults(container, []);
      return;
    }
    fetchJson(apiUrl + '?action=account_search&q=' + encodeURIComponent(query) + accountQuerySuffix(taxRate))
      .then(function (result) {
        if (result.ok && result.data && result.data.success) {
          renderAccountResults(container, (result.data.data && result.data.data.items) || [], onPick);
        }
      })
      .catch(function () {
        renderAccountResults(container, []);
      });
  }

  function applyContactChoice(id, label, documentLocale) {
    if (contactIdInput) {
      contactIdInput.value = id || '';
      contactIdInput.dispatchEvent(new Event('change', { bubbles: true }));
    }
    var localeSelect = document.getElementById('dg-voucher-document-locale');
    if (localeSelect && localeSelect.getAttribute('data-manual') !== '1' && documentLocale) {
      localeSelect.value = documentLocale;
    }
    if (contactSearch) {
      contactSearch.value = label || '';
    }
    if (supplierInput && !supplierInput.value) {
      supplierInput.value = label || '';
    }
    if (contactResults) {
      contactResults.hidden = true;
      contactResults.innerHTML = '';
    }
    if (contactMatchList) {
      contactMatchList.hidden = true;
      contactMatchList.innerHTML = '';
    }
    if (contactMatchHint) {
      contactMatchHint.hidden = true;
      contactMatchHint.textContent = '';
    }
    syncContactValidation();
  }

  function renderContactResults(items) {
    if (!contactResults) {
      return;
    }
    if (!items || items.length === 0) {
      contactResults.hidden = false;
      contactResults.innerHTML = '<div class="dg-voucher-contact-results__empty">' + dgScriptText('Keine passenden Kontakte gefunden.') + '</div>';
      return;
    }
    contactResults.hidden = false;
    contactResults.innerHTML = items.map(function (item) {
      return (
        '<button type="button" class="dg-voucher-contact-results__item" data-id="' + item.id + '" data-label="' + escapeHtml(item.label) + '" data-document-locale="' + escapeHtml(item.document_locale || '') + '">' +
          '<span class="dg-voucher-contact-results__label">' + escapeHtml(item.label) + '</span>' +
          (item.meta ? '<span class="dg-voucher-contact-results__meta">' + escapeHtml(item.meta) + '</span>' : '') +
        '</button>'
      );
    }).join('');

    contactResults.querySelectorAll('.dg-voucher-contact-results__item').forEach(function (btn) {
      btn.addEventListener('click', function () {
        applyContactChoice(btn.getAttribute('data-id') || '', btn.getAttribute('data-label') || '', btn.getAttribute('data-document-locale') || '');
      });
    });
  }

  function searchContacts(query) {
    if (!contactResults || query.length < 1) {
      renderContactResults([]);
      return;
    }
    fetchJson(apiUrl + '?action=contacts&q=' + encodeURIComponent(query))
      .then(function (result) {
        if (result.ok && result.data && result.data.success) {
          renderContactResults((result.data.data && result.data.data.items) || []);
        }
      })
      .catch(function () {
        renderContactResults([]);
      });
  }

  function setContactMatchVatId(value) {
    if (contactMatchVatInput) {
      contactMatchVatInput.value = value ? String(value) : '';
    }
  }

  function renderContactMatch(payload) {
    if (!contactMatchList || !contactMatchHint) {
      return;
    }
    var data = payload || {};
    var items = data.items || [];
    var hint = data.hint || '';
    var ambiguous = !!data.ambiguous;

    if (hint) {
      contactMatchHint.hidden = false;
      contactMatchHint.textContent = hint;
    } else {
      contactMatchHint.hidden = true;
      contactMatchHint.textContent = '';
    }

    if (!items.length) {
      contactMatchList.hidden = true;
      contactMatchList.innerHTML = '';
      return;
    }

    contactMatchList.hidden = false;
    contactMatchList.innerHTML = items.map(function (item, index) {
      var highlight = !ambiguous && items.length === 1 && index === 0
        ? ' dg-voucher-contact-results__item--suggest'
        : '';
      return (
        '<button type="button" class="dg-voucher-contact-results__item' + highlight + '" data-id="' + item.id + '" data-label="' + escapeHtml(item.label) + '" data-document-locale="' + escapeHtml(item.document_locale || '') + '">' +
          '<span class="dg-voucher-contact-results__label">' + escapeHtml(item.label) + '</span>' +
          (item.meta ? '<span class="dg-voucher-contact-results__meta">' + escapeHtml(item.meta) + '</span>' : '') +
        '</button>'
      );
    }).join('');

    contactMatchList.querySelectorAll('.dg-voucher-contact-results__item').forEach(function (btn) {
      btn.addEventListener('click', function () {
        applyContactChoice(btn.getAttribute('data-id') || '', btn.getAttribute('data-label') || '', btn.getAttribute('data-document-locale') || '');
      });
    });
  }

  function runContactMatch(options) {
    if (readOnly || !contactMatchWrap) {
      return Promise.resolve(null);
    }
    options = options || {};
    if (options.vatId != null) {
      setContactMatchVatId(options.vatId);
    }

    var params = new URLSearchParams();
    params.set('action', 'contact_match');
    var vatId = contactMatchVatInput ? contactMatchVatInput.value.trim() : '';
    var name = options.name != null
      ? String(options.name).trim()
      : (supplierInput ? supplierInput.value.trim() : '');
    var supplierNumber = contactMatchSupplierNumber
      ? contactMatchSupplierNumber.value.trim()
      : '';
    var voucherId = draftIdInput ? parseInt(draftIdInput.value, 10) || 0 : 0;

    if (vatId) {
      params.set('vat_id', vatId);
    }
    if (name) {
      params.set('name', name);
    }
    if (supplierNumber) {
      params.set('supplier_number', supplierNumber);
    }
    if (voucherId > 0) {
      params.set('voucher_id', String(voucherId));
    }

    if (!vatId && !name && !supplierNumber && voucherId <= 0) {
      renderContactMatch({
        items: [],
        hint: dgScriptText('Kein passender Kontakt — bitte wählen oder später anlegen.'),
      });
      return Promise.resolve(null);
    }

    return fetchJson(apiUrl + '?' + params.toString())
      .then(function (result) {
        if (result.ok && result.data && result.data.success) {
          renderContactMatch(result.data.data || {});
          return result.data.data || null;
        }
        renderContactMatch({
          items: [],
          hint: dgScriptText('Kontaktvorschlag konnte nicht geladen werden.'),
        });
        return null;
      })
      .catch(function () {
        renderContactMatch({
          items: [],
          hint: dgScriptText('Kontaktvorschlag konnte nicht geladen werden.'),
        });
        return null;
      });
  }

  window.dgVoucherContactMatch = {
    run: runContactMatch,
    setVatId: setContactMatchVatId,
    applyChoice: applyContactChoice,
  };

  function reindexBookingRows() {
    if (!bookingBody) {
      return;
    }
    var rows = bookingBody.querySelectorAll('.dg-voucher-split__row');
    rows.forEach(function (row, index) {
      row.setAttribute('data-line-index', String(index));
      var accountField = row.querySelector('.dg-voucher-split-account');
      var grossField = row.querySelector('.dg-voucher-split-gross');
      var taxField = row.querySelector('select[name*="[tax_rate]"], .dg-voucher-split-tax');
      if (accountField) {
        accountField.name = 'lines[' + index + '][account_number]';
      }
      if (grossField) {
        grossField.name = 'lines[' + index + '][gross_amount]';
      }
      if (taxField) {
        taxField.name = 'lines[' + index + '][tax_rate]';
      }
    });
  }

  function bindBookingRow(row) {
    if (!row || readOnly) {
      return;
    }
    var accountField = row.querySelector('.dg-voucher-split-account');
    var queryField = row.querySelector('.dg-voucher-split-account-query');
    var resultsEl = row.querySelector('.dg-voucher-split-search-results');
    var grossField = row.querySelector('.dg-voucher-split-gross');
    var removeBtn = row.querySelector('.dg-voucher-split-remove');

    if (queryField && accountField) {
      queryField.addEventListener('focus', function () {
        queryField.select();
      });

      queryField.addEventListener('input', debounce(function () {
        var q = (queryField.value || '').trim();

        if (q === '') {
          accountField.value = '';
          queryField.classList.remove('dg-input--error');
          renderAccountResults(resultsEl, []);
          onBookingInput();
          return;
        }

        var pickedMatch = q.match(/^(\d+)\s*—\s*(.+)$/);
        if (pickedMatch) {
          accountField.value = pickedMatch[1];
          onBookingInput();
          return;
        }

        if (/^\d+$/.test(q)) {
          accountField.value = q;
          queryField.classList.remove('dg-input--error');
          // Ziffern: Vorschläge mit Kontoname (nicht nur stille Lookup).
          if (q.length >= 2) {
            searchAccounts(q, resultsEl, function (number, name, taxRate) {
              setRowAccount(row, number, name, taxRate);
            }, rowTaxRate(row));
          } else {
            renderAccountResults(resultsEl, []);
          }
          if (q.length >= 4) {
            fetchJson(apiUrl + '?action=account&number=' + encodeURIComponent(q) + accountLookupSuffix())
              .then(function (result) {
                if (queryField.value.trim() !== q) {
                  return;
                }
                if (result.ok && result.data && result.data.success && result.data.data) {
                  var acc = result.data.data;
                  queryField.value = formatAccountLabel(acc.account_number, acc.name);
                  accountField.value = String(acc.account_number || '');
                  queryField.classList.remove('dg-input--error');
                  renderAccountResults(resultsEl, []);
                  applyAccountTaxRate(row, acc.suggested_tax_rate);
                } else {
                  queryField.classList.add('dg-input--error');
                }
                onBookingInput();
              })
              .catch(function () {
                if (queryField.value.trim() === q) {
                  queryField.classList.add('dg-input--error');
                }
              });
          } else {
            onBookingInput();
          }
          return;
        }

        accountField.value = '';
        searchAccounts(q, resultsEl, function (number, name, taxRate) {
          setRowAccount(row, number, name, taxRate);
        }, rowTaxRate(row));
      }, 300));
    }

    if (grossField) {
      grossField.addEventListener('input', onBookingInput);
    }

    var taxField = row.querySelector('select[name*="[tax_rate]"], .dg-voucher-split-tax');
    if (taxField) {
      taxField.addEventListener('change', function () {
        onBookingInput();
        var q = (queryField && queryField.value || '').trim();
        if (queryField && resultsEl && q.length >= 2 && !/^\d+$/.test(q) && q.indexOf(' — ') === -1) {
          searchAccounts(q, resultsEl, function (number, name, taxRate) {
            setRowAccount(row, number, name, taxRate);
          }, rowTaxRate(row));
        } else if (accountField && queryField && (accountField.value || '').replace(/\D/g, '') !== '') {
          revalidateBookingAccounts();
        }
      });
    }

    if (removeBtn) {
      removeBtn.addEventListener('click', function () {
        var rows = bookingBody ? bookingBody.querySelectorAll('.dg-voucher-split__row') : [];
        if (rows.length <= 1) {
          if (accountField) {
            accountField.value = '';
          }
          if (queryField) {
            queryField.value = '';
            queryField.classList.remove('dg-input--error');
          }
          if (grossField) {
            grossField.value = '';
          }
          onBookingInput();
          return;
        }
        row.remove();
        reindexBookingRows();
        onBookingInput();
      });
    }
  }

  function addBookingRow() {
    if (!bookingBody || !bookingRowTemplate) {
      return;
    }
    var clone = bookingRowTemplate.content.cloneNode(true);
    var row = clone.querySelector('.dg-voucher-split__row');
    if (!row) {
      return;
    }
    var taxField = row.querySelector('.dg-voucher-split-tax');
    if (taxField) {
      var typeCfg = getReverseChargeTypeConfig();
      var allowed = typeCfg ? typeCfg.allowedTaxRates : [0, 7, 19];
      var defaultRate = typeCfg ? String(typeCfg.defaultTaxRate || 19) : '19';
      taxField.innerHTML = allowed.map(function (rate) {
        return '<option value="' + rate + '">' + rate + ' %</option>';
      }).join('');
      taxField.value = defaultRate;
    }
    bookingBody.appendChild(row);
    reindexBookingRows();
    bindBookingRow(row);
  }

  if (typeSelect) {
    typeSelect.addEventListener('change', function () {
      if (typeHint) {
        typeHint.textContent = typeDescriptions[typeSelect.value] || '';
      }
      syncDocumentKindField();
      syncInvoiceNumberField();
      syncIncomeMode();
      syncPaymentStatusOptions();
      syncArapUi();
      revalidateBookingAccounts();
    });
  }

  if (documentKindSelect && documentKindSelect.tagName === 'SELECT') {
    documentKindSelect.addEventListener('change', function () {
      syncDocumentStatusField();
      syncInvoiceNumberField();
      syncArapUi();
      syncGiftSectionVisibility();
      syncOfferValidUntil(getDocumentKind() === 'offer');
      refreshReverseChargePreview();
      if (paymentTermsSection) {
        paymentTermsSection.hidden = !(getVoucherType() === 'income' && isBookableDocumentKind());
      }
    });
  }

  if (giftBody) {
    giftBody.querySelectorAll('.dg-voucher-gift__row').forEach(bindGiftRow);
    reindexGiftRows();
    syncGiftSum();
  }
  if (giftAddBtn) {
    giftAddBtn.addEventListener('click', function () {
      addGiftRow();
    });
  }
  syncGiftSectionVisibility();

  function setInvoiceRequired(required) {
    var invoiceInput = document.getElementById('dg-voucher-invoice-number');
    var invoiceLabel = document.getElementById('dg-voucher-invoice-label');
    if (invoiceInput) {
      if (required) {
        invoiceInput.setAttribute('required', 'required');
      } else {
        invoiceInput.removeAttribute('required');
      }
    }
    if (invoiceLabel) {
      invoiceLabel.textContent = required ? dgScriptText('Rechnungsnummer *') : dgScriptText('Rechnungsnummer');
    }
  }

  function syncInvoiceNumberField() {
    var invoiceInput = document.getElementById('dg-voucher-invoice-number');
    var invoiceHint = document.getElementById('dg-voucher-invoice-hint');
    var autoTypes = config.autoInvoiceTypes || {};
    var kindLabels = config.documentKindNumberLabels || {};
    if (!invoiceInput || !typeSelect || readOnly) {
      return;
    }

    var voucherType = typeSelect.value;
    var documentKind = getDocumentKind();
    var rangeLabel = voucherType === 'income' && documentKind
      ? (kindLabels[documentKind] || '')
      : (autoTypes[voucherType] || '');
    var isAuto = rangeLabel !== '';
    var isSaved = invoiceInput.getAttribute('data-saved-invoice') === '1';
    var isExpense = voucherType === 'expense' || voucherType === 'expense_reduction';
    var previewUrl = apiUrl + '?action=invoice_number_preview&voucher_type=' + encodeURIComponent(voucherType);
    if (voucherType === 'income' && documentKind) {
      previewUrl += '&document_kind=' + encodeURIComponent(documentKind);
    }

    if (isAuto) {
      // Automatische Nummer aus dem Nummernkreis – nie Pflichtfeld.
      setInvoiceRequired(false);
      invoiceInput.readOnly = true;
      invoiceInput.classList.add('dg-input--computed');
      invoiceInput.removeAttribute('name');
      if (invoiceHint) {
        invoiceHint.hidden = false;
        if (isSaved) {
          invoiceHint.innerHTML = dgScriptText('Aus dem Nummernkreis „') + escapeHtml(rangeLabel) + dgScriptText('“, nachträglich nicht änderbar.');
        } else {
          invoiceHint.innerHTML = dgScriptText('Wird beim Speichern automatisch aus dem Nummernkreis „') + escapeHtml(rangeLabel) + dgScriptText('“ vergeben (Vorschau).');
        }
      }
      if (!isSaved) {
        fetchJson(previewUrl)
          .then(function (result) {
            if (result.ok && result.data && result.data.success && result.data.data && result.data.data.number) {
              invoiceInput.value = result.data.data.number;
            }
          })
          .catch(function () {});
      }
      invoiceInput.setAttribute('data-was-auto', '1');
      return;
    }

    invoiceInput.readOnly = false;
    invoiceInput.classList.remove('dg-input--computed');
    invoiceInput.setAttribute('name', 'invoice_number');
    if (invoiceInput.getAttribute('data-was-auto') === '1') {
      invoiceInput.value = '';
    }
    if (invoiceHint) {
      invoiceHint.hidden = true;
      invoiceHint.textContent = '';
    }
    invoiceInput.setAttribute('data-was-auto', '0');
    // Bei Ausgaben ist die Rechnungsnummer Pflicht.
    setInvoiceRequired(isExpense);
  }

  if (typeSelect) {
    syncDocumentKindField();
    syncDocumentPositionTextsField();
    syncInvoiceNumberField();
    var invoiceInputInit = document.getElementById('dg-voucher-invoice-number');
    if (invoiceInputInit && ((config.autoInvoiceTypes || {})[typeSelect.value] || (getVoucherType() === 'income' && (config.documentKindNumberLabels || {})[getDocumentKind()]))) {
      invoiceInputInit.setAttribute('data-was-auto', '1');
    }
  }

  if (invoiceItemsBody) {
    invoiceItemsBody.querySelectorAll('.dg-voucher-items__row').forEach(bindInvoiceItemRow);
    ensureTrailingInvoiceItemRow();
    syncInvoiceItemsSum();
  }

  syncIncomeMode();
  bindLegalClausesUi();
  bindPaymentTermsUi();
  syncLegalClauseSuggestions();
  updateLegalClausesPreview();
  syncPaymentTermsSection();

  if (bookingBody) {
    bookingBody.querySelectorAll('.dg-voucher-split__row').forEach(bindBookingRow);
    ensureTrailingEmptyRow();
    syncReverseChargeUi();
    syncTotalsFromLines();
    refreshReverseChargePreview();
  }

  if (reverseChargeTypeSelect) {
    reverseChargeTypeSelect.addEventListener('change', onReverseChargeChange);
  }

  if (arapEnabledInput) {
    arapEnabledInput.addEventListener('change', onArapChange);
  }
  if (arapCurrentInput) {
    arapCurrentInput.addEventListener('input', onArapPercentChange);
    arapCurrentInput.addEventListener('change', onArapPercentChange);
  }
  if (voucherDateInput) {
    voucherDateInput.addEventListener('change', onArapDateChange);
  }
  if (deliveryDateInput) {
    deliveryDateInput.addEventListener('change', onArapDateChange);
  }
  syncArapUi();
  syncContactValidation();

  var paymentStatusSelect = document.getElementById('dg-voucher-payment-status');
  var paymentStatusHint = document.getElementById('dg-voucher-payment-status-hint');
  var paymentStatusHints = config.paymentStatusHints || {};
  if (paymentStatusSelect && paymentStatusHint) {
    paymentStatusSelect.addEventListener('change', function () {
      paymentStatusHint.textContent = paymentStatusHints[paymentStatusSelect.value] || '';
      if (paymentStatusSelect.value === 'tip') {
        applyTipDefaultAccount();
      }
    });
  }
  syncPaymentStatusOptions();

  var documentLocaleSelect = document.getElementById('dg-voucher-document-locale');
  if (documentLocaleSelect) {
    documentLocaleSelect.addEventListener('change', function () {
      documentLocaleSelect.setAttribute('data-manual', '1');
    });
  }

  if (contactSearch && !readOnly) {
    contactSearch.addEventListener('input', debounce(function () {
      if (contactIdInput) {
        contactIdInput.value = '';
      }
      searchContacts(contactSearch.value.trim());
      syncContactValidation();
    }, 300));

    contactSearch.addEventListener('focus', function () {
      var value = contactSearch.value.trim();
      if (value.length >= 1) {
        searchContacts(value);
      }
    });

    contactSearch.addEventListener('blur', function () {
      syncContactValidation();
    });

    document.addEventListener('click', function (event) {
      if (!contactResults || contactResults.hidden) {
        return;
      }
      if (event.target === contactSearch || contactResults.contains(event.target)) {
        return;
      }
      contactResults.hidden = true;
    });
  }

  if (contactMatchRun && !readOnly) {
    contactMatchRun.addEventListener('click', function () {
      runContactMatch();
    });
  }

  if (!readOnly && contactMatchWrap && (!contactIdInput || !(parseInt(contactIdInput.value, 10) > 0))) {
    var initialName = supplierInput ? supplierInput.value.trim() : '';
    if (initialName !== '') {
      runContactMatch({ name: initialName });
    }
  }

  document.addEventListener('click', function (event) {
    document.querySelectorAll('.dg-voucher-split-search-results').forEach(function (el) {
      var wrap = el.closest('.dg-voucher-split-account-wrap');
      if (!el.hidden && wrap && !wrap.contains(event.target)) {
        el.hidden = true;
      }
    });
    document.querySelectorAll('.dg-voucher-items-search-results').forEach(function (el) {
      var wrap = el.closest('.dg-voucher-items-article-wrap');
      if (!el.hidden && wrap && !wrap.contains(event.target)) {
        el.hidden = true;
      }
    });
  });

  form.addEventListener('submit', function (event) {
    if (readOnly) {
      return;
    }
    ensureGrossBeforeSubmit();
    if (!hasSelectedContact()) {
      event.preventDefault();
      syncContactValidation();
      showSaveBlocked(
        dgScriptText('Beleg speichern nicht möglich: Bitte unter „Lieferant / Kontakt“ einen gespeicherten Kontakt aus der Vorschlagsliste wählen.'),
        contactSearch
      );
      return;
    }
    var saveError = document.getElementById('dg-voucher-save-error');
    if (saveError) {
      saveError.hidden = true;
    }
    if (grossInput && !String(grossInput.value || '').trim()) {
      event.preventDefault();
      showSaveBlocked(
        dgScriptText('Bitte mindestens eine Rechnungsposition mit Artikel/Leistung und Betrag erfassen (Artikel aus der Suche auswählen).'),
        invoiceItemsSection || grossInput
      );
      return;
    }
    syncReverseChargeUi();
    reindexBookingRows();
    reindexInvoiceItems();
    reindexGiftRows();
  });

  /**
   * Erlös → items[]; Ausgabe → Split-Zeilen (Konto leer) + Summary für Notizen.
   *
   * @param {Array<Object>} rawLines BO2 extract.lines
   * @return {{mode: string, count: number, summaryLines: string[], skipped: number, skippedEmptyTitle: number, skippedNoAmount: number, skippedTitles: string[]}}
   */
  function applyOcrExtractLines(rawLines) {
    var parsed = normalizeOcrExtractLines(rawLines);
    var emptyResult = {
      mode: 'none',
      count: 0,
      summaryLines: [],
      skipped: parsed.skippedEmptyTitle + parsed.skippedNoAmount,
      skippedEmptyTitle: parsed.skippedEmptyTitle,
      skippedNoAmount: parsed.skippedNoAmount,
      skippedTitles: parsed.skippedTitles,
    };
    if (parsed.lines.length === 0) {
      return emptyResult;
    }
    if (readOnly) {
      emptyResult.mode = 'readonly';
      return emptyResult;
    }
    var filled = usesIncomeItems()
      ? fillInvoiceItemsFromOcr(parsed.lines)
      : fillBookingSplitsFromOcr(parsed.lines);
    filled.skipped = parsed.skippedEmptyTitle + parsed.skippedNoAmount;
    filled.skippedEmptyTitle = parsed.skippedEmptyTitle;
    filled.skippedNoAmount = parsed.skippedNoAmount;
    filled.skippedTitles = parsed.skippedTitles;
    return filled;
  }

  function normalizeOcrExtractLines(rawLines) {
    // BO4d — gemeinsame Logik in vendor/dg-voucher-ocr-apply.mjs (window.dgVoucherOcrApply)
    if (window.dgVoucherOcrApply && typeof window.dgVoucherOcrApply.normalizeOcrExtractLines === 'function') {
      return window.dgVoucherOcrApply.normalizeOcrExtractLines(rawLines);
    }
    return {
      lines: [],
      skippedEmptyTitle: Array.isArray(rawLines) ? rawLines.length : 0,
      skippedNoAmount: 0,
      skippedTitles: [],
    };
  }

  function ocrLineSummary(line) {
    var kindLabel = line.catalog_kind === 'product' ? dgScriptText('Artikel') : dgScriptText('Leistung');
    var qty = formatAmount(line.quantity).replace(/,00$/, '');
    return kindLabel + ': ' + line.title
      + ' · ' + qty + ' ' + line.unit
      + ' · ' + formatAmount(line.gross_amount) + ' €'
      + ' · ' + line.tax_rate + ' %';
  }

  function fillInvoiceItemsFromOcr(lines) {
    if (!invoiceItemsBody || !invoiceItemRowTemplate) {
      return { mode: 'none', count: 0, summaryLines: [], skipped: 0, skippedEmptyTitle: 0, skippedNoAmount: 0, skippedTitles: [] };
    }
    invoiceItemsBody.innerHTML = '';
    lines.forEach(function (line) {
      addInvoiceItemRow();
      var row = invoiceItemsBody.querySelector('.dg-voucher-items__row:last-child');
      if (!row) {
        return;
      }
      var queryField = row.querySelector('.dg-voucher-items-article-query');
      var idField = row.querySelector('.dg-voucher-items-article-id');
      var kindField = row.querySelector('.dg-voucher-items-catalog-kind');
      var numberField = row.querySelector('.dg-voucher-items-article-number');
      var titleField = row.querySelector('.dg-voucher-items-title');
      var taxTypeField = row.querySelector('.dg-voucher-items-tax-type');
      var qtyField = row.querySelector('.dg-voucher-items-quantity');
      var unitField = row.querySelector('.dg-voucher-items-unit');
      var priceField = row.querySelector('.dg-voucher-items-unit-price');
      var taxField = row.querySelector('.dg-voucher-items-tax');
      var grossField = row.querySelector('.dg-voucher-items-gross');
      if (idField) {
        idField.value = line.match_article_id ? String(line.match_article_id) : '';
      }
      if (kindField) {
        kindField.value = line.catalog_kind;
      }
      if (numberField) {
        numberField.value = line.sku || '';
      }
      if (titleField) {
        titleField.value = line.title;
      }
      if (queryField) {
        var kindLabel = line.catalog_kind === 'product' ? dgScriptText('Artikel') : dgScriptText('Leistung');
        if (line.match_article_id && line.match_label) {
          queryField.value = line.match_label;
        } else {
          queryField.value = (line.sku ? line.sku + ' — ' : '') + line.title + ' (' + kindLabel + dgScriptText(', aus Beleg)');
        }
      }
      if (qtyField) {
        qtyField.value = formatAmount(line.quantity).replace(/,00$/, '') || '1';
      }
      if (unitField) {
        unitField.value = line.unit;
      }
      if (priceField) {
        priceField.value = formatAmount(line.unit_price_gross);
      }
      if (grossField) {
        grossField.value = formatAmount(line.gross_amount);
      }
      if (taxField) {
        taxField.value = String(line.tax_rate);
      }
      if (taxTypeField) {
        taxTypeField.value = line.tax_rate === 7 ? 'ust7' : (line.tax_rate === 0 ? 'ust0' : 'ust19');
      }
      updateInvoiceItemLineTotal(row, true);
    });
    ensureTrailingInvoiceItemRow();
    reindexInvoiceItems();
    syncInvoiceItemsSum();
    syncBookingFromItems();
    return {
      mode: 'items',
      count: lines.length,
      summaryLines: lines.map(ocrLineSummary),
    };
  }

  function fillBookingSplitsFromOcr(lines) {
    if (!bookingBody || !bookingRowTemplate) {
      return { mode: 'none', count: 0, summaryLines: [], skipped: 0, skippedEmptyTitle: 0, skippedNoAmount: 0, skippedTitles: [] };
    }
    bookingBody.innerHTML = '';
    lines.forEach(function (line) {
      addBookingRow();
      var row = bookingBody.querySelector('.dg-voucher-split__row:last-child');
      if (!row) {
        return;
      }
      var grossField = row.querySelector('.dg-voucher-split-gross');
      var taxField = row.querySelector('select[name*="[tax_rate]"], .dg-voucher-split-tax');
      var accountField = row.querySelector('.dg-voucher-split-account');
      var queryField = row.querySelector('.dg-voucher-split-account-query');
      if (grossField) {
        grossField.value = formatAmount(line.gross_amount);
      }
      if (taxField) {
        taxField.value = String(line.tax_rate);
      }
      if (accountField) {
        accountField.value = '';
      }
      if (queryField) {
        queryField.value = '';
        queryField.placeholder = line.title.slice(0, 80);
      }
    });
    reindexBookingRows();
    onBookingInput();
    var desc = document.querySelector('#dg-voucher-form input[name="description"], textarea[name="description"]');
    if (desc && !String(desc.value || '').trim()) {
      desc.value = lines.map(function (line) { return line.title; }).join('; ').slice(0, 500);
      desc.dispatchEvent(new Event('input', { bubbles: true }));
    }
    return {
      mode: 'splits',
      count: lines.length,
      summaryLines: lines.map(ocrLineSummary),
    };
  }

  window.dgVoucherFormApi = {
    addBookingRow: addBookingRow,
    addInvoiceItemRow: addInvoiceItemRow,
    addGiftRow: addGiftRow,
    reindexBookingRows: reindexBookingRows,
    reindexInvoiceItems: reindexInvoiceItems,
    reindexGiftRows: reindexGiftRows,
    syncContactValidation: syncContactValidation,
    onBookingInput: onBookingInput,
    syncIncomeMode: syncIncomeMode,
    syncInvoiceNumberField: syncInvoiceNumberField,
    applyOcrExtractLines: applyOcrExtractLines,
  };
})();
