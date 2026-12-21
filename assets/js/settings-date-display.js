(function () {
  var form = document.getElementById('dg-date-display-form');
  var dataNode = document.getElementById('dg-date-display-preview-data');
  var dateOut = document.getElementById('dg-date-display-preview-date');
  var dateTimeOut = document.getElementById('dg-date-display-preview-datetime');
  var zoneSelect = document.getElementById('dg-date-display-timezone');
  if (!form || !dataNode || !dateOut || !dateTimeOut || !zoneSelect) {
    return;
  }

  var matrix = {};
  try {
    matrix = JSON.parse(dataNode.textContent || '{}');
  } catch (error) {
    return;
  }

  function selected(name) {
    var field = form.querySelector('input[name="' + name + '"]:checked');
    return field ? field.value : '';
  }

  function setChoiceText(input, text) {
    var node = input.nextSibling;
    while (node && node.nodeType !== Node.TEXT_NODE) {
      node = node.nextSibling;
    }
    if (node) {
      node.textContent = ' ' + text;
    }
  }

  function refresh() {
    var zone = zoneSelect.value;
    var dateFormat = selected('date_format');
    var timeFormat = selected('time_format');
    var row = matrix[zone] && matrix[zone][dateFormat] ? matrix[zone][dateFormat][timeFormat] : null;
    if (!row) {
      return;
    }
    dateOut.textContent = row.date;
    dateTimeOut.textContent = row.datetime;

    form.querySelectorAll('input[name="date_format"]').forEach(function (input) {
      var preview = matrix[zone] && matrix[zone][input.value] ? matrix[zone][input.value][timeFormat] : null;
      if (!preview) {
        return;
      }
      input.setAttribute('data-date-preview', preview.date);
      setChoiceText(input, preview.date);
    });

    form.querySelectorAll('input[name="time_format"]').forEach(function (input) {
      var preview = matrix[zone] && matrix[zone][dateFormat] ? matrix[zone][dateFormat][input.value] : null;
      if (!preview) {
        return;
      }
      setChoiceText(input, preview.datetime);
    });
  }

  form.addEventListener('change', refresh);
})();
