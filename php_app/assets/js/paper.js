/** Prints one report by itself, with the Uthenga logo on top, and leaves the page as it was. */
(function () {
  var base = document.currentScript.src.replace(/assets\/js\/paper\.js.*$/, '');
  var safe = function (v) { return String(v == null ? '' : v).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  function printPaper(html) {
    var old = document.getElementById('ut-paper'); if (old) old.remove();
    var frame = document.createElement('iframe');
    frame.id = 'ut-paper'; frame.title = 'Printing';
    frame.setAttribute('sandbox', 'allow-same-origin allow-modals'); // the paper is words and pictures, never scripts
    frame.style.cssText = 'position:fixed;left:-9999px;top:0;width:794px;height:1123px;border:0';
    frame.onload = function () { frame.contentWindow.focus(); frame.contentWindow.print(); };
    frame.srcdoc = html;
    document.body.appendChild(frame);
  }
  window.UthengaPaper = {
    file: printPaper,
    report: function (title, under, html) {
      printPaper('<!doctype html><html lang="en"><head><meta charset="utf-8"><title>' + safe(title) + '</title><style>@page{margin:16mm}body{margin:0;font:14px/1.5 Arial,Helvetica,sans-serif;color:#06283d;background:#fff}'
        + 'header{display:flex;flex-direction:row-reverse;justify-content:space-between;align-items:center;gap:24px;padding-bottom:14px;margin-bottom:20px;border-bottom:2px solid #06283d}header img{height:76px}h1{margin:0 0 4px;font-size:24px}header p{margin:0}'
        + 'table{width:100%;border-collapse:collapse}th,td{padding:7px 10px 7px 0;border-bottom:1px solid #c9d6df;text-align:left;vertical-align:top}tr{break-inside:avoid}button,svg{display:none}</style></head><body><header><img src="' + base + 'assets/images/logo-light.png" alt="Uthenga"><div><h1>'
        + safe(title) + '</h1><p>' + safe(under) + '</p></div></header>' + html + '</body></html>');
    }
  };
})();
