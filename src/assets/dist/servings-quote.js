/* Servings Quote widget. Mirrors QuoteCalculator.php exactly; no network calls,
   no tracking. The enquiry leaves via the visitor's own WhatsApp/email app. */
(function () {
  'use strict';

  // Half-up to cents, matching PHP round(); the small epsilon absorbs
  // binary floating-point error (e.g. 74.865 stored as 74.864999...).
  function round2(n) {
    var sign = n < 0 ? -1 : 1;
    return sign * Math.round(Math.abs(n) * 100 + 1e-6) / 100;
  }
  function trimNumber(n) { return String(parseFloat(n.toFixed(2))); }
  function addDays(dateStr, days) {
    var p = dateStr.split('-');
    var d = new Date(Date.UTC(+p[0], +p[1] - 1, +p[2] + days));
    return d.toISOString().slice(0, 10);
  }

  function validateTiers(service) {
    if (!service.tiers) return null;
    var name = service.name || 'Service';
    var tiers = service.tiers;
    if (!Array.isArray(tiers) || tiers.length === 0) {
      return name + ' tiers must be a non-empty list of {minGuests, pricePerGuest}.';
    }
    var serviceMin = service.minGuests || 1;
    var previous = 0;
    for (var i = 0; i < tiers.length; i++) {
      var tier = tiers[i];
      if (!tier || tier.minGuests == null || tier.pricePerGuest == null ||
          isNaN(+tier.minGuests) || isNaN(+tier.pricePerGuest)) {
        return name + ' tiers each need numeric minGuests and pricePerGuest.';
      }
      if (+tier.pricePerGuest <= 0) return name + ' tier prices must be more than 0.';
      if (+tier.minGuests < serviceMin) {
        return name + ' has a pricing tier below its minimum of ' + serviceMin + ' guests.';
      }
      if (+tier.minGuests <= previous) {
        return name + ' tier guest thresholds must be in ascending order.';
      }
      previous = +tier.minGuests;
    }
    return null;
  }

  function referenceCode(service, serviceId, guests, today) {
    var name = (service && service.name) || serviceId || '';
    var words = name.split(/[^A-Za-z]+/).filter(function (w) { return w.length > 0; });
    var initials = words.map(function (w) { return w[0].toUpperCase(); }).join('');
    if (!initials) initials = 'SQ';
    return 'SQ-' + today.replace(/-/g, '') + '-' + Math.max(guests, 0) + '-' + initials;
  }

  function calculate(config, input) {
    var errors = [], lines = [];
    var symbol = config.currencySymbol || '$';
    var today = input.today;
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
      var earliestStr = addDays(today, config.leadTimeDays || 0);
      if (input.eventDate < earliestStr) {
        errors.push('We need at least ' + config.leadTimeDays + ' days notice. The earliest available date is ' + earliestStr + '.');
      }
      if ((config.blackoutDates || []).indexOf(input.eventDate) !== -1) {
        errors.push('That date is fully booked. Please choose another date.');
      }
    }

    var pricePerGuest = service ? +service.pricePerGuest || 0 : 0;
    var tierMinGuests = null;
    if (service && service.tiers) {
      var tierError = validateTiers(service);
      if (tierError) {
        errors.push(tierError);
      } else {
        service.tiers.forEach(function (tier) {
          if (guests >= +tier.minGuests) {
            pricePerGuest = +tier.pricePerGuest;
            tierMinGuests = +tier.minGuests;
          }
        });
      }
    }

    var subtotal = 0;
    if (service && guests >= 1) {
      var amount = round2(pricePerGuest * guests);
      var label = service.name + ' × ' + guests + ' guests';
      if (tierMinGuests !== null) {
        label += ' (' + tierMinGuests + '+ guests at ' + symbol + pricePerGuest.toFixed(2) + '/guest)';
      }
      lines.push({ label: label, amount: amount });
      subtotal += amount;
    }
    (input.extraIds || []).forEach(function (id) {
      var extra = extras[id];
      if (!extra) return;
      var amt = round2(extra.price * (extra.perGuest ? Math.max(guests, 0) : 1));
      lines.push({ label: extra.perGuest ? extra.name + ' × ' + guests + ' guests' : extra.name, amount: amt });
      subtotal += amt;
    });

    var travelMiles = null, travelFee = 0;
    var perMile = Math.max(0, +config.perMile || 0);
    var rawMiles = input.travelMiles;
    if (perMile > 0 && rawMiles !== null && rawMiles !== undefined && rawMiles !== '') {
      if (isNaN(+rawMiles) || +rawMiles <= 0) {
        errors.push('Travel distance must be more than 0 miles.');
      } else {
        travelMiles = +rawMiles;
        var freeMiles = Math.max(0, +config.freeMiles || 0);
        var maxMiles = Math.max(0, +config.maxMiles || 0);
        if (maxMiles > 0 && travelMiles > maxMiles) {
          errors.push('That is beyond our travel area (up to ' + trimNumber(maxMiles) + ' miles). Please contact us and we will see what we can do.');
        }
        travelFee = round2(Math.max(0, travelMiles - freeMiles) * perMile);
        lines.push({ label: 'Travel (' + trimNumber(travelMiles) + ' miles)', amount: travelFee });
        subtotal += travelFee;
      }
    }

    subtotal = round2(subtotal);
    var tax = round2(subtotal * Math.max(0, config.taxPercent || 0) / 100);
    var total = round2(subtotal + tax);
    var deposit = round2(total * Math.min(100, Math.max(0, config.depositPercent || 0)) / 100);

    var dietaryPercents = {
      vegetarian: Math.max(0, +input.vegetarianPercent || 0),
      vegan: Math.max(0, +input.veganPercent || 0),
      glutenFree: Math.max(0, +input.glutenFreePercent || 0),
      halal: Math.max(0, +input.halalPercent || 0)
    };
    var percentSum = dietaryPercents.vegetarian + dietaryPercents.vegan +
      dietaryPercents.glutenFree + dietaryPercents.halal;
    if (percentSum > 100) {
      errors.push('Dietary percentages add up to more than 100%. Please check the vegetarian, vegan, gluten-free and halal percentages.');
    }
    var dietaryGuests = {};
    Object.keys(dietaryPercents).forEach(function (key) {
      dietaryGuests[key] = Math.ceil(Math.max(guests, 0) * dietaryPercents[key] / 100);
    });
    var dietaryTotal = dietaryGuests.vegetarian + dietaryGuests.vegan +
      dietaryGuests.glutenFree + dietaryGuests.halal;

    var validityDays = config.quoteValidityDays === undefined ? 14 : +config.quoteValidityDays;

    return {
      ok: errors.length === 0, errors: errors, lines: lines,
      subtotal: subtotal, tax: tax, total: total,
      deposit: deposit, balance: round2(total - deposit),
      vegetarianGuests: dietaryGuests.vegetarian,
      veganGuests: dietaryGuests.vegan,
      glutenFreeGuests: dietaryGuests.glutenFree,
      halalGuests: dietaryGuests.halal,
      otherGuests: Math.max(0, Math.max(guests, 0) - dietaryTotal),
      pricePerGuest: pricePerGuest, tierMinGuests: tierMinGuests,
      travelMiles: travelMiles, travelFee: travelFee,
      referenceCode: referenceCode(service, input.serviceId, guests, today),
      validUntil: validityDays > 0 ? addDays(today, validityDays) : null
    };
  }

  function summaryText(config, input, result) {
    var money = function (v) { return config.currencySymbol + v.toFixed(2); };
    var parts = ['Hello, I would like a quote please.'];
    parts.push('Quote reference: ' + result.referenceCode);
    if (input.eventDate) parts.push('Event date: ' + input.eventDate);
    var dietary = [result.vegetarianGuests + ' vegetarian'];
    if (result.veganGuests > 0) dietary.push(result.veganGuests + ' vegan');
    if (result.glutenFreeGuests > 0) dietary.push(result.glutenFreeGuests + ' gluten-free');
    if (result.halalGuests > 0) dietary.push(result.halalGuests + ' halal');
    dietary.push(result.otherGuests + ' other');
    parts.push('Guests: ' + input.guests + ' (' + dietary.join(', ') + ')');
    result.lines.forEach(function (l) { parts.push('- ' + l.label + ': ' + money(l.amount)); });
    if (result.tax > 0) parts.push('Tax: ' + money(result.tax));
    parts.push('Estimated total: ' + money(result.total));
    if (result.deposit > 0) parts.push('Deposit to book: ' + money(result.deposit) + ' (balance ' + money(result.balance) + ')');
    if (result.validUntil) parts.push('Estimate valid until: ' + result.validUntil);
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

    function fieldValue(name) {
      var el = form.querySelector('[name="' + name + '"]');
      return el ? el.value : '';
    }

    function readInput() {
      var extraIds = [];
      form.querySelectorAll('input[name="extras"]:checked').forEach(function (el) { extraIds.push(el.value); });
      var miles = fieldValue('travelMiles');
      return {
        serviceId: form.querySelector('[name="service"]').value,
        guests: parseInt(form.querySelector('[name="guests"]').value, 10) || 0,
        extraIds: extraIds,
        eventDate: form.querySelector('[name="eventDate"]').value || null,
        vegetarianPercent: parseFloat(fieldValue('vegetarianPercent')) || 0,
        veganPercent: parseFloat(fieldValue('veganPercent')) || 0,
        glutenFreePercent: parseFloat(fieldValue('glutenFreePercent')) || 0,
        halalPercent: parseFloat(fieldValue('halalPercent')) || 0,
        travelMiles: miles === '' ? null : parseFloat(miles),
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
      html += '<p class="sq-reference"><small>Quote reference: ' + result.referenceCode +
        (result.validUntil ? ' · Estimate valid until ' + result.validUntil : '') + '</small></p>';
      out.innerHTML = html;

      var text = encodeURIComponent(summaryText(config, input, result));
      if (whatsappBtn) {
        whatsappBtn.href = 'https://wa.me/' + config.whatsappNumber + '?text=' + text;
        whatsappBtn.classList.toggle('sq-disabled', !result.ok);
        whatsappBtn.setAttribute('aria-disabled', String(!result.ok));
      }
      if (emailBtn) {
        emailBtn.href = 'mailto:' + config.contactEmail + '?subject=' + encodeURIComponent('Quote enquiry ' + result.referenceCode) + '&body=' + text;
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
