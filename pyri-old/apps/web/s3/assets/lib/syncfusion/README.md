# Syncfusion EJ2 PDF Viewer - Self-Hosted Assets

These files are copied from `@syncfusion/ej2-pdfviewer` npm package and must be
self-hosted for the standalone (WASM) PDF viewer mode.

## To rebuild from npm

```bash
npm install @syncfusion/ej2-pdfviewer @syncfusion/ej2-base
cp node_modules/@syncfusion/ej2-pdfviewer/dist/ej2-pdfviewer-lib/pdfium.js apps/web/s3/assets/lib/syncfusion/ej2-pdfviewer-lib/
cp node_modules/@syncfusion/ej2-pdfviewer/dist/ej2-pdfviewer-lib/pdfium.wasm apps/web/s3/assets/lib/syncfusion/ej2-pdfviewer-lib/
```

## Files

- `ej2-pdfviewer-lib/pdfium.js` — WebAssembly loader (~206KB)
- `ej2-pdfviewer-lib/pdfium.wasm` — PDF rendering engine (~3.8MB)
- `.htaccess` — Sets correct MIME type for .wasm files

The JS library and CSS are loaded from Syncfusion CDN (see reading-interface.html).
