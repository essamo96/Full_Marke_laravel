/**
 * Shared 6-box OTP helpers: paste from Gmail, Eastern/Persian digits,
 * and iOS/Android autofill that dumps the whole code into one field.
 */
(function (global) {
  'use strict';

  var EASTERN = /[\u0660-\u0669]/g;
  var PERSIAN = /[\u06F0-\u06F9]/g;

  function toAsciiDigits(text) {
    return String(text || '')
      .replace(EASTERN, function (ch) { return String(ch.charCodeAt(0) - 0x0660); })
      .replace(PERSIAN, function (ch) { return String(ch.charCodeAt(0) - 0x06F0); });
  }

  function extract(text) {
    var ascii = toAsciiDigits(text);
    var groups = ascii.match(/\d{6}/g);
    if (groups && groups.length) return groups[0];
    return ascii.replace(/\D/g, '').slice(0, 6);
  }

  function fill(inputs, text) {
    var digits = extract(text);
    if (!digits) return digits;
    for (var i = 0; i < inputs.length; i++) {
      inputs[i].value = digits.charAt(i) || '';
    }
    var focusAt = Math.min(Math.max(digits.length, 1), inputs.length) - 1;
    if (inputs[focusAt]) inputs[focusAt].focus();
    return digits;
  }

  function clipboardText(e) {
    if (e.clipboardData) return e.clipboardData.getData('text');
    if (global.clipboardData) return global.clipboardData.getData('Text');
    return '';
  }

  function bind(inputs) {
    inputs = Array.prototype.slice.call(inputs);
    if (!inputs.length) return;

    inputs.forEach(function (input, index) {
      input.setAttribute('inputmode', 'numeric');
      input.setAttribute('maxlength', '1');
      input.setAttribute('pattern', '[0-9]*');
      input.setAttribute('autocomplete', index === 0 ? 'one-time-code' : 'off');

      input.addEventListener('paste', function (e) {
        e.preventDefault();
        e.stopPropagation();
        fill(inputs, clipboardText(e));
      });

      input.addEventListener('input', function () {
        var raw = input.value || '';
        if (raw.length > 1) {
          fill(inputs, raw);
          return;
        }
        var digit = extract(raw).slice(0, 1);
        input.value = digit;
        if (digit && inputs[index + 1]) inputs[index + 1].focus();
      });

      input.addEventListener('keydown', function (e) {
        if (e.key === 'Backspace' && !input.value && inputs[index - 1]) {
          e.preventDefault();
          inputs[index - 1].value = '';
          inputs[index - 1].focus();
        }
      });
    });

    var parent = inputs[0].parentElement;
    if (parent && !parent.dataset.otpPasteBound) {
      parent.dataset.otpPasteBound = '1';
      parent.addEventListener('paste', function (e) {
        e.preventDefault();
        fill(inputs, clipboardText(e));
      });
    }
  }

  global.StudentOtp = { extract: extract, fill: fill, bind: bind };
})(typeof window !== 'undefined' ? window : this);
