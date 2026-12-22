/**
 * Skripttexte der Oberflächensprache.
 * Fehlt ein Eintrag, bleibt der deutsche Rückfall. Der Schlüssel erscheint nicht.
 */
(function () {
  'use strict';

  function dgScriptText(german) {
    if (typeof german !== 'string' || german === '') {
      return german;
    }
    var map = window.dgScriptMap || {};
    var shown = map[german];
    return typeof shown === 'string' && shown !== '' ? shown : german;
  }

  function dgScriptTpl(german, vars) {
    var text = dgScriptText(german);
    return String(text).replace(/\{(\w+)\}/g, function (_, name) {
      return vars && Object.prototype.hasOwnProperty.call(vars, name) ? String(vars[name]) : '';
    });
  }

  window.dgScriptText = dgScriptText;
  window.dgScriptTpl = dgScriptTpl;
})();
