/* =============================================================
   ReSell Hub — shared JavaScript
   form validation, image preview, live search, bell polling
   ============================================================= */

document.addEventListener('DOMContentLoaded', function () {

  /* ---------- Confirm dialogs on destructive forms ---------- */
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (!window.confirm(form.getAttribute('data-confirm'))) {
        e.preventDefault();
      }
    });
  });

  /* ---------- Auto-hide flash messages ---------- */
  document.querySelectorAll('.flash').forEach(function (el) {
    setTimeout(function () {
      el.style.transition = 'opacity .6s ease';
      el.style.opacity = '0';
      setTimeout(function () { el.remove(); }, 700);
    }, 6000);
  });

  /* ---------- Image preview on the product form ---------- */
  var imageInput = document.getElementById('imageInput');
  if (imageInput) {
    imageInput.addEventListener('change', function () {
      var file = this.files && this.files[0];
      if (!file) return;
      if (file.size > 3 * 1024 * 1024) {
        alert('Image must be smaller than 3 MB.');
        this.value = '';
        return;
      }
      var preview = document.getElementById('imagePreview');
      preview.src = URL.createObjectURL(file);
      preview.style.display = 'block';
      document.getElementById('imageFileName').textContent = 'Selected: ' + file.name;
    });
  }

  /* ---------- Offer form validation (must be below listed price) ---------- */
  var offerForm = document.getElementById('offerForm');
  if (offerForm) {
    offerForm.addEventListener('submit', function (e) {
      var input = offerForm.querySelector('[name="offered_price"]');
      var offered = parseFloat(input.value);
      var listed = parseFloat(offerForm.getAttribute('data-list-price'));
      if (!(offered > 0) || offered >= listed) {
        e.preventDefault();
        alert('Your offer must be more than ₹0 and less than the listed price ₹' + listed + '.');
        input.focus();
      }
    });
  }

  /* ---------- Register form: password match check ---------- */
  var registerForm = document.getElementById('registerForm');
  if (registerForm) {
    registerForm.addEventListener('submit', function (e) {
      var p1 = document.getElementById('regPass').value;
      var p2 = document.getElementById('regPass2').value;
      if (p1 !== p2) {
        e.preventDefault();
        alert('Passwords do not match.');
        document.getElementById('regPass2').focus();
      }
    });
  }

  /* ---------- Live search suggestions ---------- */
  var searchInput = document.getElementById('searchInput');
  var suggestBox = document.getElementById('searchSuggest');
  if (searchInput && suggestBox) {
    var timer = null;

    function escapeHtml(s) {
      var d = document.createElement('div');
      d.textContent = s;
      return d.innerHTML;
    }

    function render(items) {
      if (!items.length) {
        suggestBox.style.display = 'none';
        return;
      }
      var html = items.map(function (it) {
        var media = it.image
          ? '<img src="' + escapeHtml(it.image) + '" alt="">'
          : '<span class="suggest-icon">' + escapeHtml(it.icon || '📦') + '</span>';
        return '<a class="suggest-item" href="' + escapeHtml(it.url) + '">' + media +
               '<div><b>' + escapeHtml(it.title) + '</b>' +
               '<small>' + escapeHtml(it.price) + ' · 📍 ' + escapeHtml(it.city) + '</small></div></a>';
      }).join('');
      suggestBox.innerHTML = html;
      suggestBox.style.display = 'block';
    }

    searchInput.addEventListener('input', function () {
      clearTimeout(timer);
      var q = this.value.trim();
      if (q.length < 2) {
        suggestBox.style.display = 'none';
        return;
      }
      timer = setTimeout(function () {
        fetch(searchInput.getAttribute('data-api') + '?q=' + encodeURIComponent(q))
          .then(function (r) { return r.json(); })
          .then(render)
          .catch(function () { /* ignore network errors */ });
      }, 300);
    });

    document.addEventListener('click', function (e) {
      if (!suggestBox.contains(e.target) && e.target !== searchInput) {
        suggestBox.style.display = 'none';
      }
    });
  }

  /* ---------- Notification bell polling (every 30 s) ---------- */
  var bellCount = document.getElementById('bellCount');
  if (bellCount) {
    setInterval(function () {
      fetch(bellCount.getAttribute('data-api'))
        .then(function (r) { return r.json(); })
        .then(function (data) {
          var n = parseInt(data.count, 10) || 0;
          bellCount.textContent = n;
          bellCount.style.display = n > 0 ? '' : 'none';
        })
        .catch(function () { /* ignore */ });
    }, 30000);
  }
});
