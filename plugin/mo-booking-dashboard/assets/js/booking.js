(function () {
  'use strict';
  var config = window.moBooking || {};
  document.querySelectorAll('.mo-booking__form').forEach(function (form) {
    var service = form.querySelector('[name="mo_service_id"]');
    var date = form.querySelector('[name="mo_date"]');
    var time = form.querySelector('[name="mo_time"]');
    var guests = form.querySelector('[name="mo_guests"]');
    var output = form.querySelector('.mo-booking__availability');
    if (!service || !date || !time || !guests || !output || !config.restUrl) return;

    var timer = null;
    function check() {
      if (!service.value || !date.value || !time.value) {
        output.textContent = '';
        output.removeAttribute('data-state');
        return;
      }
      output.textContent = (config.i18n && config.i18n.checking) || 'Checking availability…';
      var url = new URL(config.restUrl, window.location.origin);
      url.searchParams.set('service_id', service.value);
      url.searchParams.set('date', date.value);
      url.searchParams.set('time', time.value);
      url.searchParams.set('guests', guests.value || '1');

      fetch(url.toString(), { headers: { Accept: 'application/json' } })
        .then(function (response) { return response.json(); })
        .then(function (data) {
          if (data.closed) {
            output.textContent = config.i18n.closed;
            output.dataset.state = 'closed';
          } else if (data.selected && data.selected.available) {
            output.textContent = config.i18n.available + ' (' + data.selected.remaining + ')';
            output.dataset.state = 'available';
          } else {
            output.textContent = config.i18n.full;
            output.dataset.state = 'full';
          }
        })
        .catch(function () {
          output.textContent = '';
          output.removeAttribute('data-state');
        });
    }
    function schedule() {
      window.clearTimeout(timer);
      timer = window.setTimeout(check, 250);
    }
    [service, date, time, guests].forEach(function (field) {
      field.addEventListener('change', schedule);
      field.addEventListener('input', schedule);
    });
  });
})();
