(function () {
  if (window.location.hash === '#dg-article-property-groups') {
    const propertyGroups = document.getElementById('dg-article-property-groups');
    if (propertyGroups && 'open' in propertyGroups) {
      propertyGroups.open = true;
    }
  }

  const form = document.getElementById('dg-calendar-article-form');
  if (!form) {
    return;
  }

  const workSelect = document.getElementById('dg_article_work_minutes');
  const customWrap = document.getElementById('dg_article_custom_minutes_wrap');
  const customInput = document.getElementById('dg_article_custom_minutes');
  const idInput = document.getElementById('dg_article_id');
  const catalogKindInput = document.getElementById('dg_article_catalog_kind');
  const numberInput = document.getElementById('dg_article_number');
  const gtinInput = document.getElementById('dg_article_gtin');
  const classSystemInput = document.getElementById('dg_article_class_system');
  const classCodeInput = document.getElementById('dg_article_class_code');
  const classLabelInput = document.getElementById('dg_article_class_label');
  const hsCodeInput = document.getElementById('dg_article_hs_code');
  const originCountryInput = document.getElementById('dg_article_origin_country');
  const manufacturerSkuInput = document.getElementById('dg_article_manufacturer_sku');
  const titleInput = document.getElementById('dg_article_title');
  const unitInput = document.getElementById('dg_article_unit');
  const taxInput = document.getElementById('dg_article_tax_type');
  const priceInput = document.getElementById('dg_article_price');
  const areaSelect = document.getElementById('dg_article_area');
  const sortInput = document.getElementById('dg_article_sort');
  const descriptionInput = document.getElementById('dg_article_description');
  const noteInput = document.getElementById('dg_article_note');
  const warrantyKindInput = document.getElementById('dg_article_warranty_kind');
  const warrantyMonthsInput = document.getElementById('dg_article_warranty_months');
  const warrantyTextInput = document.getElementById('dg_article_warranty_text');
  const activeInput = document.getElementById('dg_article_active');
  const priceListOnlineInput = document.getElementById('dg_article_price_list_online');
  const stockFieldsWrap = document.getElementById('dg_article_stock_fields');
  const trackStockInput = document.getElementById('dg_article_track_stock');
  const trackLotInput = document.getElementById('dg_article_track_lot');
  const trackSerialInput = document.getElementById('dg_article_track_serial');
  const trackExpiryInput = document.getElementById('dg_article_track_expiry');
  const stockLotsWrap = document.getElementById('dg_article_stock_lots_wrap');
  const stockLotsBody = document.getElementById('dg_article_stock_lots_body');
  const fixedAssetFieldsWrap = document.getElementById('dg_article_fixed_asset_fields');
  const fixedAssetInput = document.getElementById('dg_article_is_fixed_asset');
  const afaPresetSelect = document.getElementById('dg_article_afa_preset');
  const usefulLifeInput = document.getElementById('dg_article_useful_life');
  const initialStockWrap = document.getElementById('dg_article_initial_stock_wrap');
  const initialStockInput = document.getElementById('dg_article_initial_stock');
  const minStockInput = document.getElementById('dg_article_min_stock');
  const stockLocationSelect = document.getElementById('dg_article_stock_location');
  const stockHallSelect = document.getElementById('dg_article_stock_hall');
  const stockShelfSelect = document.getElementById('dg_article_stock_shelf');
  const stockPlaceSelect = document.getElementById('dg_article_stock_place');
  const stockPlaceModeSelect = document.getElementById('dg_article_stock_place_mode');
  const stockPositionPreview = document.getElementById('dg_article_stock_position_preview');
  const stockPositionCodeEl = document.getElementById('dg_article_stock_position_code');
  const stockStructureEl = document.getElementById('dg-stock-structure-data');
  const purchaseFieldsWrap = document.getElementById('dg_article_purchase_fields');
  const purchaseSourcesList = document.getElementById('dg-purchase-sources-list');
  const purchaseSourceAddBtn = document.getElementById('dg-purchase-source-add');
  const variantFieldsWrap = document.getElementById('dg_article_variant_fields');
  const variantParentSelect = document.getElementById('dg_article_variant_parent');
  const variantLabelInput = document.getElementById('dg_article_variant_label');
  const packUnitFieldsWrap = document.getElementById('dg_article_pack_unit_fields');
  const packUnitsList = document.getElementById('dg-pack-units-list');
  const packUnitAddBtn = document.getElementById('dg-pack-unit-add');
  const packSuggestionEmpty = document.getElementById('dg-pack-suggestion-empty');
  const packSuggestionShipping = document.getElementById('dg-pack-suggestion-shipping');
  const packSuggestionTableWrap = document.getElementById('dg-pack-suggestion-table-wrap');
  const packSuggestionBody = document.getElementById('dg-pack-suggestion-body');
  const supplierOptionsEl = document.getElementById('dg-supplier-options');
  let supplierOptions = [];
  if (supplierOptionsEl) {
    try {
      const raw = (supplierOptionsEl.textContent || '').trim();
      const parsed = JSON.parse(raw);
      supplierOptions = Array.isArray(parsed) ? parsed : [];
    } catch (error) {
      // Fallback: ältere Seiten hatten View::escape() im Script-Tag (&quot; …)
      try {
        const decoded = document.createElement('textarea');
        decoded.innerHTML = supplierOptionsEl.textContent || '[]';
        const parsed = JSON.parse(decoded.value || '[]');
        supplierOptions = Array.isArray(parsed) ? parsed : [];
      } catch (error2) {
        supplierOptions = [];
      }
    }
  }
  let stockStructure = { halls: [], shelves: [], places: [] };
  if (stockStructureEl) {
    try {
      stockStructure = JSON.parse(stockStructureEl.textContent || '{}');
    } catch (error) {
      stockStructure = { halls: [], shelves: [], places: [] };
    }
  }
  const formTitle = document.getElementById('dg-article-form-title');
  const formPanel = document.getElementById('dg-article-form-panel');
  const submitBtn = document.getElementById('dg-article-submit');
  const cancelBtn = document.getElementById('dg-article-cancel');
  const workLabel = document.getElementById('dg_article_work_label');
  const areaLabel = document.getElementById('dg_article_area_label');
  const presets = [15, 30, 45, 60];
  const defaultNumber = numberInput ? numberInput.value : '';

  function kindLabel(kind) {
    return kind === 'product' ? dgScriptText('Artikel') : dgScriptText('Leistung');
  }

  function isProductKind() {
    return catalogKindInput && catalogKindInput.value === 'product';
  }

  function toggleKindRequirements() {
    const isProduct = isProductKind();
    if (workSelect) {
      workSelect.required = !isProduct;
    }
    if (workLabel) {
      workLabel.textContent = isProduct ? dgScriptText('Arbeitszeit') : dgScriptText('Arbeitszeit *');
    }
    if (areaSelect) {
      const needArea = !isProduct && areaSelect.getAttribute('data-staff-required') === '1';
      areaSelect.required = needArea;
      if (areaLabel) {
        areaLabel.textContent = needArea ? dgScriptText('Bereich *') : dgScriptText('Bereich');
      }
    }
    toggleCustomMinutes();
  }

  function toggleCustomMinutes() {
    const show = workSelect && workSelect.value === '__custom__';
    if (customWrap) {
      customWrap.hidden = !show;
    }
    if (customInput) {
      customInput.required = Boolean(show) && !isProductKind();
    }
  }

  function fillSelect(select, options, selectedValue, emptyLabel) {
    if (!select) {
      return;
    }
    select.innerHTML = '';
    const empty = document.createElement('option');
    empty.value = '';
    empty.textContent = emptyLabel || dgScriptText('— optional —');
    select.appendChild(empty);
    options.forEach(function (opt) {
      const option = document.createElement('option');
      option.value = String(opt.id);
      option.textContent = opt.label;
      if (String(selectedValue || '') === String(opt.id)) {
        option.selected = true;
      }
      select.appendChild(option);
    });
  }

  function selectedPlaceCode() {
    if (!stockPlaceSelect || !stockPlaceSelect.value) {
      return '';
    }
    const place = (stockStructure.places || []).find(function (p) {
      return String(p.id) === String(stockPlaceSelect.value);
    });
    return place && place.position_code ? place.position_code : '';
  }

  function updatePositionPreview() {
    const code = selectedPlaceCode();
    if (stockPositionPreview) {
      stockPositionPreview.hidden = !(catalogKindInput && catalogKindInput.value === 'product');
    }
    if (stockPositionCodeEl) {
      stockPositionCodeEl.textContent = code !== '' ? code : '—';
    }
  }

  function refreshStockCascade(preserve) {
    preserve = preserve || {};
    const locationId = stockLocationSelect ? stockLocationSelect.value : '';
    const hallId = preserve.hall && stockHallSelect ? stockHallSelect.value : '';
    const shelfId = preserve.shelf && stockShelfSelect ? stockShelfSelect.value : '';
    const placeId = preserve.place && stockPlaceSelect ? stockPlaceSelect.value : '';

    const halls = (stockStructure.halls || []).filter(function (h) {
      return !locationId || String(h.location_id) === String(locationId);
    }).map(function (h) {
      return {
        id: h.id,
        label: (h.location_code || '') + ' / ' + (h.code || ''),
      };
    });
    fillSelect(stockHallSelect, halls, hallId);

    const activeHallId = stockHallSelect ? stockHallSelect.value : '';
    const shelves = (stockStructure.shelves || []).filter(function (s) {
      if (locationId && String(s.location_id) !== String(locationId)) {
        return false;
      }
      if (activeHallId && String(s.hall_id) !== String(activeHallId)) {
        return false;
      }
      return !activeHallId ? false : true;
    }).map(function (s) {
      const cap = s.capacity_summary || dgScriptText('Regal');
      return {
        id: s.id,
        label: (s.location_code || '') + ' / ' + (s.hall_code || '') + ' / ' + (s.code || '') + ' (' + cap + ')',
      };
    });
    // Ohne Halle: leere Regalliste (nur „— optional —“)
    fillSelect(stockShelfSelect, activeHallId ? shelves : [], shelfId);

    const activeShelfId = stockShelfSelect ? stockShelfSelect.value : '';
    const articleId = idInput ? Number(idInput.value || 0) : 0;
    const places = (stockStructure.places || []).filter(function (p) {
      if (!activeShelfId || String(p.shelf_id) !== String(activeShelfId)) {
        return false;
      }
      if (p.place_mode === 'fixed' && p.fixed_article_id && articleId > 0 && Number(p.fixed_article_id) !== articleId) {
        return false;
      }
      return true;
    }).map(function (p) {
      return { id: p.id, label: p.label || p.position_code || p.code };
    });
    fillSelect(stockPlaceSelect, activeShelfId ? places : [], placeId);
    updatePositionPreview();
  }

  function setStockSelection(data) {
    if (stockLocationSelect) {
      stockLocationSelect.value = data.stock_location_id ? String(data.stock_location_id) : '';
    }
    if (stockPlaceModeSelect) {
      stockPlaceModeSelect.value = data.stock_place_mode || 'flexible';
    }
    refreshStockCascade({ hall: false, shelf: false, place: false });
    if (stockHallSelect && data.stock_hall_id) {
      stockHallSelect.value = String(data.stock_hall_id);
    }
    refreshStockCascade({ hall: true, shelf: false, place: false });
    if (stockShelfSelect && data.stock_shelf_id) {
      stockShelfSelect.value = String(data.stock_shelf_id);
    }
    refreshStockCascade({ hall: true, shelf: true, place: false });
    if (stockPlaceSelect && data.stock_place_id) {
      stockPlaceSelect.value = String(data.stock_place_id);
    }
    refreshStockCascade({ hall: true, shelf: true, place: true });
    updatePositionPreview();
  }

  function toggleStockFields() {
    const isProduct = catalogKindInput && catalogKindInput.value === 'product';
    if (stockFieldsWrap) {
      stockFieldsWrap.hidden = !isProduct;
    }
    if (fixedAssetFieldsWrap) {
      fixedAssetFieldsWrap.hidden = !isProduct;
    }
    if (purchaseFieldsWrap) {
      purchaseFieldsWrap.hidden = !isProduct;
    }
    if (variantFieldsWrap) {
      variantFieldsWrap.hidden = !isProduct;
    }
    if (packUnitFieldsWrap) {
      packUnitFieldsWrap.hidden = !isProduct;
    }
    if (initialStockWrap && idInput) {
      initialStockWrap.hidden = !isProduct || idInput.value !== '';
    }
    updatePositionPreview();
    toggleKindRequirements();
  }

  function escapeHtml(value) {
    return String(value || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function formatPriceForInput(value) {
    const number = Number(value || 0);
    return number.toFixed(2).replace('.', ',');
  }

  function renderPurchaseSources(sources) {
    if (!purchaseSourcesList) {
      return;
    }
    purchaseSourcesList.innerHTML = '';
    const rows = Array.isArray(sources) && sources.length ? sources : [{}];
    rows.forEach(function (source, index) {
      purchaseSourcesList.appendChild(buildPurchaseSourceRow(source || {}, index));
    });
  }

  function formatFactorForInput(value) {
    if (value == null || value === '') {
      return '';
    }
    const number = Number(value);
    if (!Number.isFinite(number)) {
      return '';
    }
    return String(number).replace('.', ',');
  }

  function renderPackUnits(units) {
    if (!packUnitsList) {
      return;
    }
    packUnitsList.innerHTML = '';
    const rows = Array.isArray(units) ? units : [];
    if (!rows.length) {
      return;
    }
    rows.forEach(function (unit, index) {
      packUnitsList.appendChild(buildPackUnitRow(unit || {}, index));
    });
    refreshPackParentOptions();
  }

  function renderPackSuggestion(suggestion) {
    const data = suggestion && typeof suggestion === 'object' ? suggestion : {};
    const rows = Array.isArray(data.rows) ? data.rows : [];
    const emptyNote = data.empty_note ? String(data.empty_note) : dgScriptText('Nur die Lagereinheit ist da.');
    if (packSuggestionEmpty) {
      packSuggestionEmpty.hidden = rows.length > 0;
      packSuggestionEmpty.textContent = rows.length > 0 ? '' : emptyNote;
    }
    if (packSuggestionShipping) {
      const shipping = data.shipping_weight_label ? String(data.shipping_weight_label) : '';
      packSuggestionShipping.hidden = shipping === '';
      packSuggestionShipping.textContent = shipping;
    }
    if (packSuggestionTableWrap) {
      packSuggestionTableWrap.hidden = rows.length === 0;
    }
    if (!packSuggestionBody) {
      return;
    }
    packSuggestionBody.innerHTML = rows.map(function (row) {
      const item = row && typeof row === 'object' ? row : {};
      return '<tr>'
        + '<td>' + escapeHtml(item.pack_label || '') + '</td>'
        + '<td>' + escapeHtml(item.count_label || '') + '</td>'
        + '<td>' + escapeHtml(item.chain_label || '') + '</td>'
        + '<td>' + escapeHtml(item.weight_label || '') + '</td>'
        + '<td>' + escapeHtml(item.measures_label || '') + '</td>'
        + '</tr>';
    }).join('');
  }

  function packCodeFromRow(row) {
    const codeInput = row.querySelector('.dg-pack-unit-code');
    const labelInput = row.querySelector('.dg-pack-unit-label');
    const code = codeInput ? String(codeInput.value || '').trim().toLowerCase().replace(/[^a-z0-9_\-]/g, '') : '';
    if (code) {
      return code.slice(0, 32);
    }
    const label = labelInput ? String(labelInput.value || '').trim() : '';
    return label;
  }

  function refreshPackParentOptions() {
    if (!packUnitsList) {
      return;
    }
    const rows = Array.prototype.slice.call(packUnitsList.children);
    const choices = rows.map(function (row, index) {
      const code = packCodeFromRow(row);
      const labelInput = row.querySelector('.dg-pack-unit-label');
      const label = labelInput && String(labelInput.value || '').trim() !== ''
        ? String(labelInput.value).trim()
        : (code || ('Einheit ' + String(index + 1)));
      return { code: code, label: label };
    });
    rows.forEach(function (row, index) {
      const select = row.querySelector('.dg-pack-unit-parent');
      if (!select) {
        return;
      }
      const ownCode = choices[index] ? choices[index].code : '';
      const previous = select.value || select.getAttribute('data-parent') || '';
      let html = '<option value="">' + dgScriptText('Lagereinheit') + '</option>';
      choices.forEach(function (choice) {
        if (!choice.code || choice.code === ownCode) {
          return;
        }
        const selected = previous !== '' && previous === choice.code ? ' selected' : '';
        html += '<option value="' + escapeHtml(choice.code) + '"' + selected + '>' + escapeHtml(choice.label) + '</option>';
      });
      select.innerHTML = html;
      if (previous !== '' && select.value !== previous) {
        select.value = '';
      }
      select.setAttribute('data-parent', select.value || '');
    });
  }

  function renderStockLots(lots) {
    if (!stockLotsBody) {
      return;
    }
    const rows = Array.isArray(lots) ? lots : [];
    if (stockLotsWrap) {
      stockLotsWrap.hidden = rows.length === 0;
    }
    if (!rows.length) {
      stockLotsBody.innerHTML = '<tr><td colspan="4" class="dg-muted">' + dgScriptText('Keine Einträge.') + '</td></tr>';
      return;
    }
    stockLotsBody.innerHTML = rows.map(function (lot) {
      const kind = (lot.lot_kind || 'batch') === 'serial' ? dgScriptText('Serie') : dgScriptText('Charge');
      const qty = lot.qty != null ? String(lot.qty).replace('.', ',') : '0';
      return '<tr><td>' + escapeHtml(kind) + '</td><td>' + escapeHtml(lot.lot_code || '') +
        '</td><td>' + escapeHtml(lot.expiry_date || '—') + '</td><td>' + escapeHtml(qty) + '</td></tr>';
    }).join('');
  }

  function buildPackUnitRow(unit, index) {
    const wrap = document.createElement('div');
    wrap.className = 'dg-form-grid dg-pack-unit-row';
    const salesChecked = Number(unit.is_sales_default || 0) === 1 ? ' checked' : '';
    const factor = formatFactorForInput(unit.factor_to_stock);
    const parentCode = unit.parent_pack_unit_code || '';
    wrap.innerHTML =
      '<label class="dg-field"><span>' + dgScriptText('Code') + '</span>' +
      '<input type="text" class="dg-pack-unit-code" name="pack_units[' + index + '][code]" value="' + escapeHtml(unit.code || '') + '" maxlength="32" placeholder="carton"></label>' +
      '<label class="dg-field"><span>' + dgScriptText('Bezeichnung') + '</span>' +
      '<input type="text" class="dg-pack-unit-label" name="pack_units[' + index + '][label]" value="' + escapeHtml(unit.label || '') + '" maxlength="64" placeholder="' + dgScriptText('Karton') + '"></label>' +
      '<label class="dg-field"><span>' + dgScriptText('Faktor zur Lagereinheit') + '</span>' +
      '<input type="text" name="pack_units[' + index + '][factor_to_stock]" inputmode="decimal" value="' + escapeHtml(factor) + '" placeholder="12"></label>' +
      '<label class="dg-field"><span>' + dgScriptText('Übergeordnete Einheit') + '</span>' +
      '<select class="dg-pack-unit-parent" name="pack_units[' + index + '][parent_pack_unit_code]" data-parent="' + escapeHtml(parentCode) + '">' +
      '<option value="">' + dgScriptText('Lagereinheit') + '</option></select></label>' +
      '<label class="dg-field"><span>' + dgScriptText('Barcode (optional)') + '</span>' +
      '<input type="text" name="pack_units[' + index + '][barcode]" value="' + escapeHtml(unit.barcode || '') + '" maxlength="32" inputmode="numeric"></label>' +
      '<label class="dg-field"><span><input type="checkbox" name="pack_units[' + index + '][is_sales_default]" value="1"' + salesChecked + '> ' + dgScriptText('Standard für Verkauf') + '</span></label>' +
      '<div class="dg-field dg-field--actions"><button type="button" class="dg-button dg-button--small dg-pack-unit-remove">' + dgScriptText('Entfernen') + '</button></div>';
    const removeBtn = wrap.querySelector('.dg-pack-unit-remove');
    if (removeBtn) {
      removeBtn.addEventListener('click', function () {
        wrap.remove();
        reindexPackUnits();
        refreshPackParentOptions();
      });
    }
    Array.prototype.forEach.call(wrap.querySelectorAll('.dg-pack-unit-code, .dg-pack-unit-label'), function (input) {
      input.addEventListener('input', refreshPackParentOptions);
    });
    const parentSelect = wrap.querySelector('.dg-pack-unit-parent');
    if (parentSelect) {
      parentSelect.addEventListener('change', function () {
        parentSelect.setAttribute('data-parent', parentSelect.value || '');
      });
    }
    return wrap;
  }

  function reindexPackUnits() {
    if (!packUnitsList) {
      return;
    }
    Array.prototype.forEach.call(packUnitsList.children, function (row, index) {
      Array.prototype.forEach.call(row.querySelectorAll('[name]'), function (input) {
        input.name = input.name.replace(/pack_units\[\d+]/, 'pack_units[' + index + ']');
      });
    });
  }

  function buildPurchaseSourceRow(source, index) {
    const wrap = document.createElement('div');
    wrap.className = 'dg-form-grid dg-purchase-source-row';
    wrap.dataset.index = String(index);

    let supplierOptionsHtml = '<option value="">' + dgScriptText('— Freitext / kein Kontakt —') + '</option>';
    supplierOptions.forEach(function (opt) {
      const selected = Number(source.supplier_contact_id || 0) === Number(opt.id) ? ' selected' : '';
      supplierOptionsHtml += '<option value="' + String(opt.id) + '"' + selected + '>' + escapeHtml(opt.label) + '</option>';
    });

    const preferredChecked = source.is_preferred ? ' checked' : '';
    const price = source.purchase_price != null && source.purchase_price !== ''
      ? formatPriceForInput(source.purchase_price)
      : '';
    const minOrderQty = source.min_order_qty != null && source.min_order_qty !== ''
      ? String(source.min_order_qty).replace('.', ',')
      : '';
    const leadTimeDays = source.lead_time_days != null && source.lead_time_days !== ''
      ? String(source.lead_time_days)
      : '';
    const orderUnitCode = source.order_unit_code != null ? String(source.order_unit_code) : '';

    wrap.innerHTML =
      '<label class="dg-field dg-field--wide"><span>' + dgScriptText('Firma / Lieferant (Kontakt)') + '</span>' +
      '<select name="purchase_sources[' + index + '][supplier_contact_id]" data-purchase-supplier-contact>' + supplierOptionsHtml + '</select></label>' +
      '<label class="dg-field"><span>' + dgScriptText('Lieferant (Freitext, falls nicht in Kontakten)') + '</span>' +
      '<input type="text" name="purchase_sources[' + index + '][supplier_name]" value="' + escapeHtml(source.supplier_name || '') + '" maxlength="191" data-purchase-supplier-name></label>' +
      '<p class="dg-field-hint dg-field--wide" data-purchase-amazon-hint hidden>' + dgScriptText('Amazon erkannt: ASIN unter Lieferanten-Artikelnr. eintragen und diese Quelle als bevorzugt markieren.') + '</p>' +
      '<label class="dg-field"><span>' + dgScriptText('EK-Preis (netto)') + '</span>' +
      '<input type="text" name="purchase_sources[' + index + '][purchase_price]" inputmode="decimal" value="' + escapeHtml(price) + '" placeholder="0,00"></label>' +
      '<label class="dg-field"><span>' + dgScriptText('Währung') + '</span>' +
      '<input type="text" name="purchase_sources[' + index + '][currency]" value="' + escapeHtml(source.currency || 'EUR') + '" maxlength="3"></label>' +
      '<label class="dg-field dg-field--wide"><span>' + dgScriptText('Bestell-URL / Shop') + '</span>' +
      '<input type="url" name="purchase_sources[' + index + '][order_url]" value="' + escapeHtml(source.order_url || '') + '" placeholder="https://…" maxlength="500"></label>' +
      '<label class="dg-field"><span>' + dgScriptText('Lieferanten-Artikelnr.') + '</span>' +
      '<input type="text" name="purchase_sources[' + index + '][external_sku]" value="' + escapeHtml(source.external_sku || '') + '" maxlength="100" placeholder="' + dgScriptText('z. B. ASIN') + '">' +
      '<span class="dg-field-hint">' + dgScriptText('Bei Amazon Business: ASIN hier eintragen (10 Zeichen).') + '</span></label>' +
      '<label class="dg-field"><span>' + dgScriptText('Notiz') + '</span>' +
      '<input type="text" name="purchase_sources[' + index + '][note]" value="' + escapeHtml(source.note || '') + '" maxlength="500"></label>' +
      '<label class="dg-field"><span>' + dgScriptText('Mindestmenge') + '</span>' +
      '<input type="text" name="purchase_sources[' + index + '][min_order_qty]" inputmode="decimal" value="' + escapeHtml(minOrderQty) + '" placeholder="' + dgScriptText('leer = keine Angabe') + '">' +
      '<span class="dg-field-hint">' + dgScriptText('Optional. Leer bleibt leer.') + '</span></label>' +
      '<label class="dg-field"><span>' + dgScriptText('Lieferzeit (Tage)') + '</span>' +
      '<input type="text" name="purchase_sources[' + index + '][lead_time_days]" inputmode="numeric" value="' + escapeHtml(leadTimeDays) + '" placeholder="' + dgScriptText('leer = keine Angabe') + '">' +
      '<span class="dg-field-hint">' + dgScriptText('Optional. Leer bleibt leer.') + '</span></label>' +
      '<label class="dg-field"><span>' + dgScriptText('Bestelleinheit') + '</span>' +
      '<input type="text" name="purchase_sources[' + index + '][order_unit_code]" value="' + escapeHtml(orderUnitCode) + '" maxlength="32" placeholder="' + dgScriptText('leer = Lagereinheit') + '">' +
      '<span class="dg-field-hint">' + dgScriptText('Leer = Lagereinheit.') + '</span></label>' +
      '<label class="dg-field"><span><input type="checkbox" name="purchase_sources[' + index + '][is_preferred]" value="1"' + preferredChecked + '> ' + dgScriptText('Bevorzugt (Nachbestellen)') + '</span></label>' +
      '<div class="dg-field dg-field--actions"><button type="button" class="dg-button dg-button--small dg-purchase-source-remove">' + dgScriptText('Entfernen') + '</button></div>';

    const removeBtn = wrap.querySelector('.dg-purchase-source-remove');
    if (removeBtn) {
      removeBtn.addEventListener('click', function () {
        wrap.remove();
        reindexPurchaseSources();
        if (purchaseSourcesList && !purchaseSourcesList.children.length) {
          renderPurchaseSources([{}]);
        }
      });
    }
    wireAmazonSupplierHint(wrap);
    return wrap;
  }

  function supplierTextLooksLikeAmazon(text) {
    return /amazon/i.test(String(text || ''));
  }

  function wireAmazonSupplierHint(row) {
    const hint = row.querySelector('[data-purchase-amazon-hint]');
    const nameInput = row.querySelector('[data-purchase-supplier-name]');
    const contactSelect = row.querySelector('[data-purchase-supplier-contact]');
    if (!hint) {
      return;
    }
    function refreshAmazonHint() {
      let hit = supplierTextLooksLikeAmazon(nameInput ? nameInput.value : '');
      if (!hit && contactSelect && contactSelect.selectedIndex >= 0) {
        const opt = contactSelect.options[contactSelect.selectedIndex];
        hit = supplierTextLooksLikeAmazon(opt ? opt.text : '');
      }
      if (hit) {
        hint.removeAttribute('hidden');
      } else {
        hint.setAttribute('hidden', 'hidden');
      }
    }
    if (nameInput) {
      nameInput.addEventListener('input', refreshAmazonHint);
      nameInput.addEventListener('change', refreshAmazonHint);
    }
    if (contactSelect) {
      contactSelect.addEventListener('change', refreshAmazonHint);
    }
    refreshAmazonHint();
  }

  function reindexPurchaseSources() {
    if (!purchaseSourcesList) {
      return;
    }
    Array.prototype.forEach.call(purchaseSourcesList.children, function (row, index) {
      row.dataset.index = String(index);
      Array.prototype.forEach.call(row.querySelectorAll('[name]'), function (input) {
        input.name = input.name.replace(/purchase_sources\[\d+]/, 'purchase_sources[' + index + ']');
      });
    });
  }

  function clearPropertyValues() {
    form.querySelectorAll('[data-property-id]').forEach(function (el) {
      const type = el.getAttribute('data-property-type') || 'text';
      if (type === 'boolean' || type === 'multi_select') {
        el.checked = false;
      } else {
        el.value = '';
      }
    });
  }

  function fillPropertyValues(values) {
    clearPropertyValues();
    const map = values && typeof values === 'object' ? values : {};
    form.querySelectorAll('[data-property-id]').forEach(function (el) {
      const pid = String(el.getAttribute('data-property-id') || '');
      if (!pid || (!Object.prototype.hasOwnProperty.call(map, pid) && !Object.prototype.hasOwnProperty.call(map, Number(pid)))) {
        return;
      }
      const raw = Object.prototype.hasOwnProperty.call(map, pid) ? map[pid] : map[Number(pid)];
      const type = el.getAttribute('data-property-type') || 'text';
      if (type === 'boolean') {
        el.checked = raw === true || raw === 1 || raw === '1';
        return;
      }
      if (type === 'multi_select') {
        const selected = Array.isArray(raw) ? raw.map(String) : [];
        el.checked = selected.indexOf(String(el.value)) !== -1;
        return;
      }
      if (type === 'decimal' && raw != null && raw !== '') {
        let dec = String(raw).replace('.', ',');
        if (dec.indexOf(',') !== -1) {
          dec = dec.replace(/0+$/, '').replace(/,$/, '');
        }
        el.value = dec;
        return;
      }
      el.value = raw == null ? '' : String(raw);
    });
  }

  function resetForm() {
    form.reset();
    if (idInput) {
      idInput.value = '';
    }
    if (numberInput) {
      numberInput.value = defaultNumber;
    }
    if (activeInput) {
      activeInput.checked = true;
    }
    if (priceListOnlineInput) {
      priceListOnlineInput.checked = true;
    }
    if (formTitle) {
      formTitle.textContent = dgScriptText('Neu anlegen');
    }
    if (submitBtn) {
      submitBtn.textContent = dgScriptText('Speichern');
    }
    if (cancelBtn) {
      cancelBtn.hidden = true;
    }
    if (formPanel) {
      formPanel.open = false;
    }
    toggleCustomMinutes();
    toggleStockFields();
    if (trackStockInput) {
      trackStockInput.checked = false;
    }
    if (trackLotInput) {
      trackLotInput.checked = false;
    }
    if (trackSerialInput) {
      trackSerialInput.checked = false;
    }
    if (trackExpiryInput) {
      trackExpiryInput.checked = false;
    }
    renderStockLots([]);
    if (fixedAssetInput) {
      fixedAssetInput.checked = false;
    }
    if (afaPresetSelect) {
      afaPresetSelect.value = '';
    }
    if (variantParentSelect) {
      variantParentSelect.value = '';
    }
    if (variantLabelInput) {
      variantLabelInput.value = '';
    }
    if (usefulLifeInput) {
      usefulLifeInput.value = '';
    }
    if (classSystemInput) {
      classSystemInput.value = '';
    }
    if (classCodeInput) {
      classCodeInput.value = '';
    }
    if (classLabelInput) {
      classLabelInput.value = '';
    }
    if (hsCodeInput) {
      hsCodeInput.value = '';
    }
    if (originCountryInput) {
      originCountryInput.value = '';
    }
    if (manufacturerSkuInput) {
      manufacturerSkuInput.value = '';
    }
    if (initialStockInput) {
      initialStockInput.value = '';
    }
    if (minStockInput) {
      minStockInput.value = '';
    }
    if (stockLocationSelect) stockLocationSelect.value = '';
    if (stockPlaceModeSelect) stockPlaceModeSelect.value = 'flexible';
    refreshStockCascade({ hall: false, shelf: false, place: false });
    renderPurchaseSources([{}]);
    renderPackUnits([]);
    renderPackSuggestion(null);
    clearPropertyValues();
  }

  function setWorkMinutes(minutes) {
    if (!workSelect) {
      return;
    }
    const value = Number(minutes || 0);
    if (value < 1) {
      workSelect.value = '0';
    } else if (presets.includes(value)) {
      workSelect.value = String(value);
    } else {
      workSelect.value = '__custom__';
      if (customInput) {
        customInput.value = String(value);
      }
    }
    toggleCustomMinutes();
  }

  document.querySelectorAll('.dg-cal-edit-article').forEach(function (button) {
    button.addEventListener('click', function () {
      let data;
      try {
        data = JSON.parse(button.getAttribute('data-article') || '{}');
      } catch (error) {
        return;
      }

      const kind = data.catalog_kind || 'service';

      if (idInput) {
        idInput.value = data.id || '';
      }
      if (catalogKindInput) {
        catalogKindInput.value = kind;
      }
      if (numberInput) {
        numberInput.value = data.article_number || '';
      }
      if (gtinInput) {
        gtinInput.value = data.gtin || '';
      }
      if (classSystemInput) {
        classSystemInput.value = data.class_system || '';
      }
      if (classCodeInput) {
        classCodeInput.value = data.class_code || '';
      }
      if (classLabelInput) {
        classLabelInput.value = data.class_label || '';
      }
      if (hsCodeInput) {
        hsCodeInput.value = data.hs_code || '';
      }
      if (originCountryInput) {
        originCountryInput.value = data.origin_country || '';
      }
      if (manufacturerSkuInput) {
        manufacturerSkuInput.value = data.manufacturer_sku || '';
      }
      if (titleInput) {
        titleInput.value = data.title || '';
      }
      if (unitInput) {
        unitInput.value = data.unit || 'Stück';
      }
      if (taxInput) {
        taxInput.value = data.tax_type || 'ust19';
      }
      if (priceInput) {
        priceInput.value = formatPriceForInput(data.price_gross);
      }
      const minutes = data.work_minutes != null ? Number(data.work_minutes) : (kind === 'product' ? 0 : 30);
      setWorkMinutes(minutes);
      if (areaSelect) {
        areaSelect.value = data.area_id ? String(data.area_id) : '0';
      }
      if (sortInput) {
        sortInput.value = String(data.sort_order || 0);
      }
      if (descriptionInput) {
        descriptionInput.value = data.description || '';
      }
      if (noteInput) {
        noteInput.value = data.note || '';
      }
      if (warrantyKindInput) {
        warrantyKindInput.value = data.warranty_kind || 'none';
      }
      if (warrantyMonthsInput) {
        warrantyMonthsInput.value = String(data.warranty_months || 0);
      }
      if (warrantyTextInput) {
        warrantyTextInput.value = data.warranty_text || '';
      }
      if (activeInput) {
        activeInput.checked = Number(data.is_active || 0) === 1;
      }
      if (priceListOnlineInput) {
        priceListOnlineInput.checked = Number(data.price_list_online ?? 1) === 1;
      }
      if (trackStockInput) {
        trackStockInput.checked = Boolean(data.track_stock);
      }
      if (trackLotInput) {
        trackLotInput.checked = Number(data.track_lot || 0) === 1;
      }
      if (trackSerialInput) {
        trackSerialInput.checked = Number(data.track_serial || 0) === 1;
      }
      if (trackExpiryInput) {
        trackExpiryInput.checked = Number(data.track_expiry || 0) === 1;
      }
      renderStockLots(data.stock_lots || []);
      if (fixedAssetInput) {
        fixedAssetInput.checked = Number(data.is_fixed_asset || 0) === 1;
      }
      if (afaPresetSelect) {
        afaPresetSelect.value = data.fixed_asset_afa_preset || '';
      }
      if (usefulLifeInput) {
        usefulLifeInput.value = data.fixed_asset_useful_life_years != null && data.fixed_asset_useful_life_years !== ''
          ? String(data.fixed_asset_useful_life_years)
          : '';
      }
      if (variantParentSelect) {
        variantParentSelect.value = data.variant_parent_id ? String(data.variant_parent_id) : '';
      }
      if (variantLabelInput) {
        variantLabelInput.value = data.variant_label || '';
      }
      if (minStockInput) {
        minStockInput.value = data.min_stock != null ? String(data.min_stock).replace('.', ',') : '';
      }
      setStockSelection(data);
      if (initialStockInput) {
        initialStockInput.value = '';
      }
      toggleStockFields();
      updatePositionPreview();
      renderPurchaseSources(data.purchase_sources || [{}]);
      renderPackUnits(data.pack_units || []);
      renderPackSuggestion(data.pack_suggestion || null);
      fillPropertyValues(data.property_values || {});
      if (formTitle) {
        formTitle.textContent = kindLabel(kind) + ' ' + dgScriptText('bearbeiten');
      }
      if (submitBtn) {
        submitBtn.textContent = dgScriptText('Änderungen speichern');
      }
      if (cancelBtn) {
        cancelBtn.hidden = false;
      }
      if (formPanel) {
        formPanel.open = true;
      }
      form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  if (workSelect) {
    workSelect.addEventListener('change', toggleCustomMinutes);
  }
  if (catalogKindInput) {
    catalogKindInput.addEventListener('change', toggleStockFields);
  }
  if (stockLocationSelect) {
    stockLocationSelect.addEventListener('change', function () {
      refreshStockCascade({ hall: false, shelf: false, place: false });
    });
  }
  if (stockHallSelect) {
    stockHallSelect.addEventListener('change', function () {
      refreshStockCascade({ hall: true, shelf: false, place: false });
    });
  }
  if (stockShelfSelect) {
    stockShelfSelect.addEventListener('change', function () {
      refreshStockCascade({ hall: true, shelf: true, place: false });
    });
  }
  if (stockPlaceSelect) {
    stockPlaceSelect.addEventListener('change', updatePositionPreview);
  }
  if (cancelBtn) {
    cancelBtn.addEventListener('click', resetForm);
  }

  if (purchaseSourceAddBtn) {
    purchaseSourceAddBtn.addEventListener('click', function () {
      if (!purchaseSourcesList) {
        return;
      }
      const index = purchaseSourcesList.children.length;
      purchaseSourcesList.appendChild(buildPurchaseSourceRow({}, index));
    });
  }

  if (packUnitAddBtn) {
    packUnitAddBtn.addEventListener('click', function () {
      if (!packUnitsList) {
        return;
      }
      const index = packUnitsList.children.length;
      packUnitsList.appendChild(buildPackUnitRow({}, index));
      refreshPackParentOptions();
    });
  }

  toggleCustomMinutes();
  toggleStockFields();
  refreshStockCascade({ hall: false, shelf: false, place: false });
  renderPurchaseSources([{}]);
  renderPackUnits([]);
  renderPackSuggestion(null);

  const urlParams = new URLSearchParams(window.location.search);
  if (urlParams.get('focus') === 'stock') {
    if (catalogKindInput) {
      catalogKindInput.value = 'product';
    }
    toggleStockFields();
    if (formTitle) {
      formTitle.textContent = dgScriptText('Artikel mit Lagerführung anlegen');
    }
    if (formPanel) {
      formPanel.open = true;
      formPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    if (trackStockInput) {
      trackStockInput.checked = true;
    }
  }

  const editArticleId = urlParams.get('edit_article');
  if (editArticleId) {
    const editBtn = document.querySelector('.dg-cal-edit-article[data-article-id="' + editArticleId + '"]');
    if (editBtn) {
      editBtn.click();
    }
  } else if (urlParams.get('focus') === 'article_form') {
    if (formPanel) {
      formPanel.open = true;
    }
    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
})();
