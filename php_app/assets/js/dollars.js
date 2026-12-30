/* Writes the dollar price beside every kwacha price, wherever it stands and whenever it changes. The rate is the office's own. */
(function () {
  'use strict';
  var RATE = Number(document.currentScript.dataset.rate);
  if (!(RATE > 0)) return;
  var PRICE = /(^|[^A-Za-z])(?:MK|MWK)[ \u00a0]?(-?(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?)(?:[ \u00a0]?(million|[mk])(?![A-Za-z]))?/gi, SKIP = 's,del,script,style,noscript,textarea,svg,canvas,iframe,code,.usd,.ps,[data-no-usd],[contenteditable="true"]';
  var TIP = 'At MK ' + RATE.toLocaleString('en') + ' for one US dollar';
  /* Rounded up to the next cent, as the server does, so the two never differ. */
  function dollars(number, size) {
    var mwk = Number(String(number).replace(/,/g, '')) * ({ million: 1e6, m: 1e6, k: 1e3 }[(size || '').toLowerCase()] || 1);
    if (!mwk) return '';
    var usd = Math.ceil(Math.abs(mwk) / RATE * 100 - 0.000001) / 100;
    return (mwk < 0 ? '-' : '') + '$' + usd.toLocaleString('en', { minimumFractionDigits: usd % 1 ? 2 : 0, maximumFractionDigits: 2 });
  }
  function inWords(text) {
    return text.replace(PRICE, function (all, before, number, size, at) { var d = dollars(number, size); return d && !/^\s*\((?:US)?-?\$/.test(text.slice(at + all.length)) ? all + ' (' + d + ')' : all; });
  }
  function write(node) {
    var text = node.nodeValue, spots = [], m, home = node.parentElement;
    if (!home || !/MK|MWK/i.test(text) || home.closest(SKIP)) return;
    if (home.tagName === 'OPTION') { if (home.hasAttribute('value')) { var full = inWords(text); if (full !== text) node.nodeValue = full; } return; }
    PRICE.lastIndex = 0;
    while ((m = PRICE.exec(text))) { var d = dollars(m[2], m[3]); if (d && !/^\s*\((?:US)?-?\$/.test(text.slice(PRICE.lastIndex))) spots.push([PRICE.lastIndex, d]); }
    // From the end, so the earlier places stay where they were.
    for (var i = spots.length - 1; i >= 0; i--) {
      if (spots[i][0] < node.nodeValue.length) node.splitText(spots[i][0]);
      else if (node.nextSibling && node.nextSibling.className === 'usd') node.nextSibling.remove();
      var s = document.createElement('span'); s.className = 'usd'; s.title = TIP; s.append(' ', document.createElement('span')); s.lastChild.textContent = '(' + spots[i][1] + ')';
      node.after(s);
    }
  }
  function walk(root) {
    if (root.nodeType === 3) return write(root);
    if (root.nodeType !== 1 || root.closest(SKIP) || !/MK|MWK/i.test(root.textContent)) return;
    var list = [], w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    while (w.nextNode()) list.push(w.currentNode);
    list.forEach(write);
  }
  function start() {
    walk(document.body);
    var watch = new MutationObserver(function (changes) {
      changes.forEach(function (c) {
        if (c.type === 'characterData') { var after = c.target.nextSibling; if (after && after.className === 'usd') after.remove(); if (c.target.isConnected) write(c.target); }
        else c.addedNodes.forEach(function (n) { if (n.isConnected && n.className !== 'usd') walk(n); });
      });
      watch.takeRecords(); // what we just wrote ourselves
    });
    watch.observe(document.body, { childList: true, characterData: true, subtree: true });
  }
  window.UthengaDollars = inWords;
  if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);
})();
