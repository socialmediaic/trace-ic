// guarda utms de la sesion y agrega ?_p=/ruta-actual a los links de trace
(function () {
  var TRACE_HOST = 'trace.icontinental.edu.pe';
  var STORAGE_KEY = 'trace_ic_utms';
  var UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'ad_id', 'placement'];

  try {
    var params = new URLSearchParams(window.location.search);
    var stored = {};
    try {
      stored = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '{}');
    } catch (e) {}

    var updated = false;
    UTM_KEYS.forEach(function (key) {
      if (params.has(key) && params.get(key)) {
        stored[key] = params.get(key);
        updated = true;
      }
    });
    if (updated) {
      sessionStorage.setItem(STORAGE_KEY, JSON.stringify(stored));
    }

    function decorateLinks() {
      var links = document.querySelectorAll('a[href*="' + TRACE_HOST + '"]');
      var currentPath = window.location.pathname || '/';
      for (var i = 0; i < links.length; i++) {
        try {
          var url = new URL(links[i].href);
          if (!url.searchParams.has('_p')) {
            url.searchParams.set('_p', currentPath);
          }
          Object.keys(stored).forEach(function (k) {
            if (!url.searchParams.has(k) && stored[k]) {
              url.searchParams.set(k, stored[k]);
            }
          });
          links[i].href = url.toString();
        } catch (err) {}
      }
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', decorateLinks);
    } else {
      decorateLinks();
    }
  } catch (e) {}
})();
