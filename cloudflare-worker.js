/**
 * Conv2PDF proxy for shared hosting that blocks api.conv2pdf.com
 *
 * Deploy on Cloudflare Workers (free):
 * 1. Go to https://dash.cloudflare.com/ → Workers & Pages → Create Worker
 * 2. Paste this code and deploy
 * 3. Copy your worker URL, e.g. https://pdf-proxy.your-name.workers.dev
 * 4. On your server, edit pdf_to_word/.env:
 *    CONV2PDF_API_BASE_URL=https://pdf-proxy.your-name.workers.dev/v1
 * 5. Upload the updated .env and refresh status.php
 *
 * The API key stays in your PHP .env file. This worker only forwards requests.
 */

const UPSTREAM = 'https://api.conv2pdf.com';

export default {
  async fetch(request) {
    const incoming = new URL(request.url);

    if (!incoming.pathname.startsWith('/v1/')) {
      return new Response('Conv2PDF proxy ready. Use /v1/... paths.', {
        status: 200,
        headers: { 'Content-Type': 'text/plain; charset=utf-8' },
      });
    }

    const target = UPSTREAM + incoming.pathname + incoming.search;
    const headers = new Headers(request.headers);
    headers.delete('Host');

    const init = {
      method: request.method,
      headers,
      redirect: 'manual',
    };

    if (request.method !== 'GET' && request.method !== 'HEAD') {
      init.body = request.body;
    }

    try {
      const response = await fetch(target, init);
      const outHeaders = new Headers(response.headers);
      outHeaders.set('Access-Control-Allow-Origin', '*');

      return new Response(response.body, {
        status: response.status,
        statusText: response.statusText,
        headers: outHeaders,
      });
    } catch (error) {
      return new Response(
        JSON.stringify({ error: 'proxy_failed', message: String(error) }),
        {
          status: 502,
          headers: { 'Content-Type': 'application/json; charset=utf-8' },
        }
      );
    }
  },
};
