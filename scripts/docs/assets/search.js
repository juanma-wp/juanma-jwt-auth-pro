/* Client-side search for the whole site and instant filtering of the guide list.
   Both read the static index built with the pages, so nothing is sent anywhere. */
(function () {
  'use strict';
  var fold = function (value) {
    return value.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '');
  };
  var terms = function (query) {
    return fold(query).split(/[^a-z0-9#._-]+/).filter(function (term) { return term.length > 1 || /[0-9]/.test(term); });
  };
  var escapeHtml = function (value) {
    return value.replace(/[&<>"]/g, function (character) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[character];
    });
  };
  var plural = function (count, one, many) { return count + ' ' + (count === 1 ? one : many); };

  // ---------------------------------------------------------------- guide list
  var list = document.querySelector('[data-filter-list]');
  if (list) {
    var form = document.querySelector('[data-filter-form]');
    var input = form.querySelector('input[name="q"]');
    var count = form.querySelector('.search-count');
    var chips = Array.prototype.slice.call(form.querySelectorAll('.chip'));
    var cards = Array.prototype.slice.call(list.children);
    var category = '';
    var apply = function () {
      var wanted = terms(input.value);
      var shown = 0;
      cards.forEach(function (card) {
        var haystack = fold(card.getAttribute('data-search') || '');
        var matches = (!category || card.getAttribute('data-category') === category) &&
          wanted.every(function (term) { return haystack.indexOf(term) !== -1; });
        card.hidden = !matches;
        if (matches) shown++;
      });
      count.textContent = shown === cards.length && !wanted.length && !category
        ? plural(cards.length, 'guide', 'guides')
        : plural(shown, 'guide', 'guides') + ' of ' + cards.length;
    };
    form.addEventListener('submit', function (event) {
      if (input.value.trim()) return; // Empty field: let the browser open site search.
      event.preventDefault();
    });
    input.addEventListener('input', apply);
    chips.forEach(function (chip) {
      chip.addEventListener('click', function () {
        category = chip.getAttribute('data-category');
        chips.forEach(function (other) { other.setAttribute('aria-pressed', String(other === chip)); });
        apply();
      });
    });
    apply();
  }

  // --------------------------------------------------------------- site search
  var results = document.getElementById('search-results');
  if (!results) return;
  var searchForm = document.getElementById('search-form');
  var field = document.getElementById('search-input');
  var status = document.getElementById('search-count');
  var kindChips = Array.prototype.slice.call(document.querySelectorAll('#search-kinds .chip'));
  var entries = null;
  var kind = '';
  var loading = null;

  var snippet = function (text, wanted) {
    var folded = fold(text);
    var at = -1;
    for (var i = 0; i < wanted.length && at === -1; i++) at = folded.indexOf(wanted[i]);
    var start = at === -1 ? 0 : Math.max(0, at - 90);
    var piece = text.slice(start, start + 240).trim();
    var html = escapeHtml((start > 0 ? '…' : '') + piece + (start + 240 < text.length ? '…' : ''));
    wanted.forEach(function (term) {
      var pattern = term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      html = html.replace(new RegExp('(?![^<]*>)(' + pattern + ')', 'gi'), '<mark>$1</mark>');
    });
    return html;
  };

  var score = function (entry, wanted) {
    var title = fold(entry.title);
    var heading = fold(entry.heading || '');
    var text = fold(entry.text);
    var total = 0;
    for (var i = 0; i < wanted.length; i++) {
      var term = wanted[i];
      var inText = text.indexOf(term) !== -1;
      if (!inText && title.indexOf(term) === -1 && heading.indexOf(term) === -1) return 0;
      if (title.indexOf(term) !== -1) total += 8;
      if (heading.indexOf(term) !== -1) total += 5;
      if (inText) total += Math.min(4, text.split(term).length - 1);
    }
    if (wanted.length > 1 && text.indexOf(wanted.join(' ')) !== -1) total += 6;
    return total;
  };

  var render = function () {
    var query = field.value.trim();
    var wanted = terms(query);
    if (!entries) { status.textContent = 'Loading the index…'; return; }
    if (!wanted.length) {
      results.innerHTML = '';
      status.textContent = 'Type to search ' + entries.length + ' sections of the documentation and the guides.';
      return;
    }
    var hits = entries.filter(function (entry) { return !kind || entry.kind === kind; })
      .map(function (entry) { return { entry: entry, score: score(entry, wanted) }; })
      .filter(function (hit) { return hit.score > 0; })
      .sort(function (a, b) { return b.score - a.score || a.entry.title.localeCompare(b.entry.title); })
      .slice(0, 40);
    status.textContent = hits.length ? plural(hits.length, 'result', 'results') + ' for “' + query + '”'
      : 'No results for “' + query + '”. Try fewer or different words.';
    results.innerHTML = hits.map(function (hit) {
      var entry = hit.entry;
      var where = [entry.kind === 'Docs' ? 'Docs' : 'Guide', entry.category, entry.title].filter(Boolean).join(' · ');
      return '<li><a class="search-hit" href="' + escapeHtml(entry.url) + '">' +
        '<p class="where">' + escapeHtml(where) + '</p>' +
        '<h2>' + escapeHtml(entry.heading || entry.title) + '</h2>' +
        '<p>' + snippet(entry.text, wanted) + '</p></a></li>';
    }).join('');
  };

  var load = function () {
    if (loading) return loading;
    loading = fetch('/assets/search-index.json').then(function (response) {
      if (!response.ok) throw new Error('HTTP ' + response.status);
      return response.json();
    }).then(function (data) {
      entries = data.entries;
      render();
    }).catch(function () {
      status.textContent = 'The search index could not be loaded. Use the documentation menu instead.';
    });
    return loading;
  };

  searchForm.addEventListener('submit', function (event) { event.preventDefault(); });
  field.addEventListener('input', function () {
    render();
    var url = field.value.trim() ? '?q=' + encodeURIComponent(field.value.trim()) : location.pathname;
    history.replaceState(null, '', url);
  });
  kindChips.forEach(function (chip) {
    chip.addEventListener('click', function () {
      kind = chip.getAttribute('data-kind');
      kindChips.forEach(function (other) { other.setAttribute('aria-pressed', String(other === chip)); });
      render();
    });
  });
  var initial = new URLSearchParams(location.search).get('q');
  if (initial) field.value = initial;
  field.focus();
  load();
})();
