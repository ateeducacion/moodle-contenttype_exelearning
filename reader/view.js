import './exe-external-media-host.min.js';
import { mountPackage, readPackage, readPackageResponse, ZipReadError } from './package-reader.min.js';

async function request(url) {
  const response = await fetch(url, { credentials: 'same-origin', mode: 'same-origin' });
  if (!response.ok) throw new Error('Package resource unavailable');
  return response;
}

async function start(frame) {
  const child = await (await request(new URL('./exe-external-media-child.min.js', import.meta.url))).text();
  const input = await load(frame);
  if (!frame.isConnected) return;
  const dispose = mountPackage(frame, input, { child });
  const observer = new MutationObserver(() => {
    if (frame.isConnected) return;
    observer.disconnect();
    dispose();
  });
  observer.observe(document.body, { childList: true, subtree: true });
}

for (const frame of document.querySelectorAll('iframe[data-exe-reader]')) {
  start(frame).catch(error => {
    const notice = document.createElement('p');
    notice.setAttribute('role', 'alert');
    const limit = error instanceof ZipReadError && ['TOO_MANY_ENTRIES', 'PACKAGE_TOO_LARGE'].includes(error.code);
    notice.textContent = (limit && frame.dataset.limit) || frame.dataset.error || 'Unable to load the package.';
    frame.replaceWith(notice);
  });
}

async function load(frame) {
  const bytes = await readPackageResponse(await request(frame.dataset.exeReader));
  const { entries } = await readPackage(bytes);
  return { entries, indexEntry: 'index.html', filename: frame.title, bytes };
}
