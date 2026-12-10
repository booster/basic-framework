// Reverse proxies sometimes return HTML rather than the provider's JSON envelope.
const http = require('http');
http.createServer((req, res) => {
  res.writeHead(500, { 'Content-Type': 'text/html' });
  res.end('<html><body>Upstream service unavailable</body></html>');
}).listen(process.env.PORT || 4501);
