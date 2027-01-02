// SPDX-License-Identifier: Apache-2.0
//
// tabs.js: a page with one never-ending request, to see the browser's HTTP/1.1 tab limit
//
// WHY THIS EXISTS: to reproduce on your own machine why a web app hangs when many tabs of it
// are open.
//
// Needs no root and changes nothing. It listens on 127.0.0.1:8080 until you stop it.
// usage: node tabs.js, then open http://127.0.0.1:8080/ in seven tabs
//
// The article that explains it:
// https://dev.to/vainamoinen/web-app-hangs-with-many-tabs-open-the-http11-tab-limit-1ijl

const http = require("http");

http.createServer((req, res) => {
  console.log(new Date().toISOString(), req.url);
  if (req.url.startsWith("/events")) {
    res.writeHead(200, { "Content-Type": "text/event-stream" });
    return res.write("data: hello\n\n"); // never ends, like a live dashboard
  }
  res.writeHead(200, { "Content-Type": "text/html" });
  res.end('<h1>Loaded</h1><script>new EventSource("/events")</script>');
}).listen(8080, "127.0.0.1");
