(function () {
  var DATE = /\b\d{1,2}\.\d{1,2}\.\d{4}(?:\s+\d{1,2}:\d{2})?\b/g;
  var MONEY = /\b\d{1,3}(?:\.\d{3})*,\d{2}(?:\s*€)?|\b\d+,\d{2}(?:\s*€)?/g;
  var IBAN = /\b[A-Z]{2}\d{2}(?:\s?[A-Z0-9]){11,30}\b/g;
  var TAX = /\b\d{2,3}\/\d{3}\/\d{4,5}\b/g;
  var FIELD = /(^|\[)(iban|bic|tax_number|vat_id|invoice_number|first_name|last_name|display_name|company_name|supplier_name|account_holder|login)(\]|$)|(^|\[)tax_numbers\[|date$|_date$|_at$/i;
  var busy = false;

  function blocked(node) {
    var el = node.parentElement;
    while (el) {
      if (el.getAttribute && el.getAttribute('translate') === 'no') {
        return true;
      }
      var tag = el.tagName;
      if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'TEXTAREA' || tag === 'NOSCRIPT' || tag === 'CODE') {
        return true;
      }
      if (el.isContentEditable) {
        return true;
      }
      el = el.parentElement;
    }
    return false;
  }

  function patterns() {
    return [DATE, MONEY, IBAN, TAX];
  }

  function wrapText(node) {
    var text = node.nodeValue;
    if (!text || !text.trim() || blocked(node)) {
      return;
    }
    var hits = [];
    patterns().forEach(function (pattern) {
      pattern.lastIndex = 0;
      var match;
      while ((match = pattern.exec(text)) !== null) {
        hits.push({ start: match.index, end: match.index + match[0].length });
        if (match[0].length === 0) {
          pattern.lastIndex += 1;
        }
      }
    });
    if (hits.length === 0) {
      return;
    }
    hits.sort(function (a, b) { return a.start - b.start || b.end - a.end; });
    var merged = [];
    hits.forEach(function (hit) {
      var last = merged[merged.length - 1];
      if (last && hit.start < last.end) {
        if (hit.end > last.end) {
          last.end = hit.end;
        }
        return;
      }
      merged.push({ start: hit.start, end: hit.end });
    });
    var frag = document.createDocumentFragment();
    var cursor = 0;
    merged.forEach(function (hit) {
      if (hit.start > cursor) {
        frag.appendChild(document.createTextNode(text.slice(cursor, hit.start)));
      }
      var span = document.createElement('span');
      span.setAttribute('translate', 'no');
      span.textContent = text.slice(hit.start, hit.end);
      frag.appendChild(span);
      cursor = hit.end;
    });
    if (cursor < text.length) {
      frag.appendChild(document.createTextNode(text.slice(cursor)));
    }
    if (node.parentNode) {
      node.parentNode.replaceChild(frag, node);
    }
  }

  function markFields(root) {
    var scope = root && root.querySelectorAll ? root : document;
    scope.querySelectorAll('input, select').forEach(function (field) {
      if (field.getAttribute('translate') === 'no') {
        return;
      }
      var name = field.getAttribute('name') || '';
      var cls = field.className || '';
      if (
        field.classList.contains('dg-date-de')
        || field.classList.contains('dg-bank-iban')
        || field.classList.contains('dg-bank-bic')
        || FIELD.test(name)
        || /\bdg-date-de\b/.test(cls)
      ) {
        field.setAttribute('translate', 'no');
      }
    });
  }

  function walk(root) {
    if (!root) {
      return;
    }
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    var nodes = [];
    var current;
    while ((current = walker.nextNode())) {
      nodes.push(current);
    }
    nodes.forEach(wrapText);
  }

  function run(root) {
    if (busy) {
      return;
    }
    busy = true;
    try {
      markFields(root || document);
      walk(root && root.nodeType === 1 ? root : document.body);
    } finally {
      busy = false;
    }
  }

  function start() {
    run(document);
    if (!window.MutationObserver || !document.body) {
      return;
    }
    var observer = new MutationObserver(function (records) {
      if (busy) {
        return;
      }
      records.forEach(function (record) {
        record.addedNodes.forEach(function (node) {
          if (node.nodeType === 1) {
            run(node);
          } else if (node.nodeType === 3) {
            wrapText(node);
          }
        });
      });
    });
    observer.observe(document.body, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
