// "Copy Markdown" on documentation pages: copies the page's Markdown twin (the same file
// "View as Markdown" opens) so a reader can paste it into an AI assistant or an editor.
// The button stays hidden without JavaScript or clipboard access; the link always works.
(function () {
  var button = document.querySelector('[data-copy-markdown]');
  if (!button || !navigator.clipboard || !window.fetch) return;
  var status = document.querySelector('.page-actions-status');
  var label = button.textContent;
  var timer;

  function show(text) {
    button.textContent = text;
    if (status) status.textContent = text;
    clearTimeout(timer);
    timer = setTimeout(function () {
      button.textContent = label;
      if (status) status.textContent = '';
    }, 2000);
  }

  function markdown() {
    return fetch(button.getAttribute('data-copy-markdown')).then(function (response) {
      if (!response.ok) throw new Error('HTTP ' + response.status);
      return response.text();
    });
  }

  button.hidden = false;
  button.addEventListener('click', function () {
    var copied;
    // Safari only allows writing to the clipboard while the click is still being handled,
    // so give it the pending text; other browsers write once the file has arrived.
    if (window.ClipboardItem && navigator.clipboard.write) {
      copied = navigator.clipboard.write([new window.ClipboardItem({
        'text/plain': markdown().then(function (text) { return new Blob([text], { type: 'text/plain' }); })
      })]);
    } else {
      copied = markdown().then(function (text) { return navigator.clipboard.writeText(text); });
    }
    copied.then(function () { show('Copied'); }, function () { show('Copy failed'); });
  });
})();
