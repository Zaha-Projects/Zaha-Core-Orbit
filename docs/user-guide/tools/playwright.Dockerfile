# Headless Chromium for the screenshots, plus PNG optimisers, the Markdown converter and Mermaid (diagrams are
# rendered to static SVG when the combined HTML is built).
# The CDN files the app's layout loads (Bootstrap, Font Awesome, the Cairo font, SweetAlert2, flatpickr, toastr, …)
# are recorded into cdn.har at BUILD time, so at run time the browser stays on the internal network.
FROM mcr.microsoft.com/playwright:v1.49.1-noble
RUN apt-get update && apt-get install -y --no-install-recommends pngquant optipng fonts-noto-core && rm -rf /var/lib/apt/lists/*
WORKDIR /tools
RUN npm init -y >/dev/null && npm install --no-audit --no-fund playwright@1.49.1 marked@15.0.4 mermaid@11.4.1 >/dev/null
COPY cdn-page.html record-cdn.mjs /tools/
RUN node /tools/record-cdn.mjs
