/* Servings Quote widget. Mirrors QuoteCalculator.php exactly; no network calls,
   no tracking. The enquiry leaves via the visitor's own WhatsApp/email app. */
(function () {
  'use strict';

  function round2(n) { return Math.round((n + Number.EPSILON) * 100) / 100; }

  function calculate(config, input) {
    var errors = [], lines = [];
    var services = {}, extras = {};
    (config.services || []).forEach(function (s) { services[s.id] = s; });
    (config.extras || []).forEach(function (e) { extras[e.id] = e; });

    var service = services[input.serviceId] || null;
    if (!service) errors.push('Please choose a service.');

    var guests = parseInt(input.guests, 10) || 0;
    if (guests < 1) errors.push('Guest count must be at least 1.');
    if (service && guests >= 1 && guests < (service.minGuests || 1)) {
      errors.push(service.name + ' needs a minimum of ' + service.minGuests + ' guests.');
    }
    if (config.maxGuests > 0 && guests > config.maxGuests) {
      errors.push('We can serve up to ' + config.maxGuests + ' guests per event. Please contact us for larger events.');
    }

    if (input.eventDate) {
      var earliest = new Date(input.today + 'T00:00:00');
      earliest.setDate(earliest.getDate() + (config.leadTimeDays || 0));
      var earliestStr = earliest.toISOString().slice(0, 10);
      if (input.eventDate < earliestStr) {
        errors.push('We need at least ' + config.leadTimeDays + ' days notice. The earliest available date is ' + earliestStr + '.');
      }
      if ((config.blackoutDates || []).indexOf(input.eventDate) !== -1) {
        errors.push('That date is fully booked. Please choose another date.');
      }
    }

    var subtotal = 0;
    if (service && guests >= 1) {
      var amount = round2(service.pricePerGuest * guests);
      lines.push({ label: service.name + ' × ' + guests + ' guests', amount: amount });
      subtotal += amount;
    }
    (input.extraIds || []).forEach(function (id) {
      var extra = extras[id];
      if (!extra) return;
      var amt = round2(extra.price * (extra.perGuest ? Math.max(guests, 0) : 1));
      lines.push({ label: extra.perGuest ? extra.name + ' × ' + guests + ' guests' : extra.name, amount: amt });
      subtotal += amt;
    });

    subtotal = round2(subtotal);
    var tax = round2(subtotal * Math.max(0, config.taxPercent || 0) / 100);
    var total = round2(subtotal + tax);
    var deposit = round2(total * Math.min(100, Math.max(0, config.depositPercent || 0)) / 100);
    var vegPercent = Math.min(100, Math.max(0, input.vegetarianPercent || 0));
    var vegGuests = Math.round(Math.max(guests, 0) * vegPercent / 100);

    return {
      ok: errors.length === 0, errors: errors, lines: lines,
      subtotal: subtotal, tax: tax, total: total,
      deposit: deposit, balance: round2(total - deposit),
      vegetarianGuests: vegGuests, otherGuests: Math.max(guests, 0) - vegGuests
    };
  }

  function summaryText(config, input, result) {
    var money = function (v) { return config.currencySymbol + v.toFixed(2); };
    var parts = ['Hello, I would like a quote please.'];
    if (input.eventDate) parts.push('Event date: ' + input.eventDate);
    parts.push('Guests: ' + input.guests + ' (' + result.vegetarianGuests + ' vegetarian, ' + result.otherGuests + ' other)');
    result.lines.forEach(function (l) { parts.push('- ' + l.label + ': ' + money(l.amount)); });
    if (result.tax > 0) parts.push('Tax: ' + money(result.tax));
    parts.push('Estimated total: ' + money(result.total));
    if (result.deposit > 0) parts.push('Deposit to book: ' + money(result.deposit) + ' (balance ' + money(result.balance) + ')');
    parts.push('This is an estimate from your website quote builder.');
    return parts.join('\n');
  }

  function init(root) {
    var config = JSON.parse(root.getAttribute('data-sq-config'));
    var today = root.getAttribute('data-sq-today');
    var form = root.querySelector('form');
    var out = root.querySelector('.sq-result');
    var errorsBox = root.querySelector('.sq-errors');
    var whatsappBtn = root.querySelector('.sq-whatsapp');
    var emailBtn = root.querySelector('.sq-email');

    function readInput() {
      var extraIds = [];
      form.querySelectorAll('input[name="extras"]:checked').forEach(function (el) { extraIds.push(el.value); });
      return {
        serviceId: form.querySelector('[name="service"]').value,
        guests: parseInt(form.querySelector('[name="guests"]').value, 10) || 0,
        extraIds: extraIds,
        eventDate: form.querySelector('[name="eventDate"]').value || null,
        vegetarianPercent: parseFloat(form.querySelector('[name="vegetarianPercent"]').value) || 0,
        today: today
      };
    }

    function render() {
      var input = readInput();
      var result = calculate(config, input);
      var money = function (v) { return config.currencySymbol + v.toFixed(2); };

      errorsBox.innerHTML = result.errors.map(function (e) { return '<p role="alert">' + e + '</p>'; }).join('');
      var html = '<ul class="sq-lines">';
      result.lines.forEach(function (l) { html += '<li><span>' + l.label + '</span><strong>' + money(l.amount) + '</strong></li>'; });
      if (result.tax > 0) html += '<li><span>Tax</span><strong>' + money(result.tax) + '</strong></li>';
      html += '<li class="sq-total"><span>Estimated total</span><strong>' + money(result.total) + '</strong></li>';
      if (result.deposit > 0) {
        html += '<li><span>Deposit to book</span><strong>' + money(result.deposit) + '</strong></li>';
        html += '<li><span>Balance before event</span><strong>' + money(result.balance) + '</strong></li>';
      }
      html += '</ul>';
      out.innerHTML = html;

      var text = encodeURIComponent(summaryText(config, input, result));
      if (whatsappBtn) {
        whatsappBtn.href = 'https://wa.me/' + config.whatsappNumber + '?text=' + text;
        whatsappBtn.classList.toggle('sq-disabled', !result.ok);
        whatsappBtn.setAttribute('aria-disabled', String(!result.ok));
      }
      if (emailBtn) {
        emailBtn.href = 'mailto:' + config.contactEmail + '?subject=' + encodeURIComponent('Quote enquiry') + '&body=' + text;
        emailBtn.classList.toggle('sq-disabled', !result.ok);
        emailBtn.setAttribute('aria-disabled', String(!result.ok));
      }
    }

    form.addEventListener('input', render);
    form.addEventListener('submit', function (e) { e.preventDefault(); render(); });
    render();
  }

  if (typeof document !== 'undefined') {
    document.querySelectorAll('[data-sq-root]').forEach(init);
  }
  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { calculate: calculate, summaryText: summaryText };
  }
})();
