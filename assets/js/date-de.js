(function () {
  function pad(value) {
    return String(value).padStart(2, '0');
  }

  function validParts(year, month, day) {
    var date = new Date(year, month - 1, day);
    return date.getFullYear() === year && date.getMonth() === month - 1 && date.getDate() === day;
  }

  function parse(value) {
    var raw = String(value || '').trim();
    var german = raw.match(/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/);
    if (german) {
      var day = parseInt(german[1], 10);
      var month = parseInt(german[2], 10);
      var year = parseInt(german[3], 10);
      return validParts(year, month, day) ? { y: year, m: month, d: day } : null;
    }
    var iso = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (iso) {
      var isoYear = parseInt(iso[1], 10);
      var isoMonth = parseInt(iso[2], 10);
      var isoDay = parseInt(iso[3], 10);
      return validParts(isoYear, isoMonth, isoDay) ? { y: isoYear, m: isoMonth, d: isoDay } : null;
    }
    return null;
  }

  function format(parts) {
    if (!parts) {
      return '';
    }
    return pad(parts.d) + '.' + pad(parts.m) + '.' + parts.y;
  }

  function formatValue(value) {
    return format(parse(value));
  }

  function addDays(value, days) {
    var parts = parse(value);
    if (!parts) {
      return '';
    }
    var date = new Date(parts.y, parts.m - 1, parts.d);
    date.setDate(date.getDate() + (parseInt(days, 10) || 0));
    return format({ y: date.getFullYear(), m: date.getMonth() + 1, d: date.getDate() });
  }

  function daysBetween(fromValue, toValue) {
    var from = parse(fromValue);
    var to = parse(toValue);
    if (!from || !to) {
      return 0;
    }
    var fromDate = new Date(from.y, from.m - 1, from.d);
    var toDate = new Date(to.y, to.m - 1, to.d);
    return Math.max(0, Math.floor((toDate.getTime() - fromDate.getTime()) / 86400000));
  }

  window.dgDateDe = {
    parse: parse,
    format: format,
    formatValue: formatValue,
    addDays: addDays,
    daysBetween: daysBetween,
  };
})();
