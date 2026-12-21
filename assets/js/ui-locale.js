document.querySelectorAll('[data-ui-locale-form]').forEach((form) => {
  const select = form.querySelector('select[name="ui_locale"]');
  if (!select || form.querySelector('.dg-form-actions')) {
    return;
  }
  select.addEventListener('change', () => {
    form.submit();
  });
});
