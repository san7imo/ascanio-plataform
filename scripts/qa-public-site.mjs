// Local, read-only browser review. Start PHP and Chrome separately; see the PUB1.5 report.
import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';

const base = new URL(process.env.PUBLIC_QA_URL ?? 'http://127.0.0.1:8115');
const debuggerUrl = new URL(
    process.env.PUBLIC_QA_CDP ?? 'http://127.0.0.1:9245',
);

for (const url of [base, debuggerUrl]) {
    assert.equal(url.protocol, 'http:');
    assert.equal(
        url.hostname,
        '127.0.0.1',
        'Only an isolated loopback environment is allowed',
    );
    assert.equal(url.username + url.password + url.search + url.hash, '');
}

const output = resolve('.local/pub15-review');
await mkdir(output, { recursive: true });
const target = await (
    await fetch(new URL('/json/new?about:blank', debuggerUrl), {
        method: 'PUT',
    })
).json();
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((done, reject) => {
    socket.addEventListener('open', done, { once: true });
    socket.addEventListener('error', reject, { once: true });
});
let sequence = 0;
const requests = new Map();
const errors = [];
let publicPage = true;
socket.addEventListener('message', ({ data }) => {
    const message = JSON.parse(data);

    if (message.id) {
        const pending = requests.get(message.id);

        if (!pending) {
            return;
        }

        clearTimeout(pending.timeout);
        requests.delete(message.id);

        if (message.error) {
            pending.reject(new Error(JSON.stringify(message.error)));
        } else {
            pending.done(message.result);
        }
    } else if (publicPage && message.method === 'Runtime.exceptionThrown') {
        errors.push(message.params.exceptionDetails.text);
    }
});
function command(method, params = {}) {
    return new Promise((done, reject) => {
        const id = ++sequence;
        const timeout = setTimeout(() => {
            requests.delete(id);
            reject(new Error(`CDP timeout: ${method}`));
        }, 20000);
        requests.set(id, { done, reject, timeout });
        socket.send(JSON.stringify({ id, method, params }));
    });
}
async function evaluate(expression) {
    const response = await command('Runtime.evaluate', {
        expression,
        awaitPromise: true,
        returnByValue: true,
    });
    assert.equal(
        response.exceptionDetails,
        undefined,
        JSON.stringify(response.exceptionDetails),
    );

    return response.result.value;
}
const pause = (ms) => new Promise((done) => setTimeout(done, ms));
async function waitFor(expression) {
    for (let attempt = 0; attempt < 80; attempt++) {
        if (await evaluate(expression)) {
            return;
        }

        await pause(100);
    }

    throw new Error(`Page condition failed: ${expression}`);
}
async function navigate(path, isPublic = true) {
    publicPage = isPublic;
    await command('Page.navigate', { url: new URL(path, base).href });
    await waitFor(
        `location.pathname === ${JSON.stringify(path)} && document.readyState === 'complete' && !!document.querySelector('h1')`,
    );
    await evaluate('document.fonts.ready.then(() => true)');
    await pause(100);
}
async function key(key, code, number) {
    await command('Input.dispatchKeyEvent', {
        type: 'keyDown',
        key,
        code,
        windowsVirtualKeyCode: number,
        ...(key === 'Enter' ? { text: '\r', unmodifiedText: '\r' } : {}),
    });
    await command('Input.dispatchKeyEvent', {
        type: 'keyUp',
        key,
        code,
        windowsVirtualKeyCode: number,
    });
    await pause(60);
}
const paths = [
    '/',
    '/distribucion-digital',
    '/publishing',
    '/identidad-visual',
    '/desarrollo-web',
    '/medios-de-comunicacion',
    '/social-media',
    '/tus-primeros-pasos',
    '/contacto',
    '/shop',
    '/product/distribucion-vevo',
    '/product/sincronizacion',
    '/product/smart-url',
    '/privacy-policy',
    '/aviso-legal',
    '/politica-de-cookies',
];
const report = {
    reviewedAt: new Date().toISOString(),
    viewportCapturesOnly: true,
    pages: [],
    interactions: {},
    links: [],
};

try {
    await command('Page.enable');
    await command('Runtime.enable');
    await command('Emulation.setEmulatedMedia', {
        features: [{ name: 'prefers-reduced-motion', value: 'reduce' }],
    });
    const localLinks = new Set();

    for (const width of [1440, 390]) {
        await command('Emulation.setDeviceMetricsOverride', {
            width,
            height: width === 390 ? 844 : 1000,
            deviceScaleFactor: 1,
            mobile: false,
        });

        for (const path of paths) {
            await navigate(path);
            const result = await evaluate(`(() => {
                const page = JSON.parse(document.getElementById('app').dataset.page);
                return {
                    path: location.pathname, width: innerWidth,
                    headings: [...document.querySelectorAll('h1')].map(e => e.textContent.trim()),
                    lang: document.documentElement.lang,
                    description: !!document.querySelector('meta[name="description"]')?.content,
                    overflow: document.documentElement.scrollWidth > innerWidth + 1,
                    brokenImages: [...document.images].filter(e => e.complete && !e.naturalWidth).map(e => e.getAttribute('src')),
                    privateProps: ['auth', 'workspace', 'documents', 'grants', 'sidebarOpen'].filter(k => k in page.props),
                    externalResources: performance.getEntriesByType('resource').filter(e => new URL(e.name).origin !== location.origin).map(e => e.name),
                    links: [...document.querySelectorAll('a[href]')].map(e => ({ href: e.href, label: (e.getAttribute('aria-label') || e.textContent || e.querySelector('img')?.alt || '').trim() })),
                    forms: document.forms.length,
                    enabledFields: [...document.querySelectorAll('input, textarea')].filter(e => !e.matches(':disabled')).length
                };
            })()`);
            assert.equal(result.headings.length, 1, `${path}: h1`);
            assert.equal(result.lang, 'es');
            assert.ok(result.description, `${path}: description`);
            assert.equal(result.overflow, false, `${width} ${path}: overflow`);
            assert.deepEqual(result.brokenImages, []);
            assert.deepEqual(result.privateProps, []);
            assert.deepEqual(result.externalResources, []);
            assert.equal(result.forms, 0);
            assert.equal(result.enabledFields, 0);
            assert.ok(
                result.links.every((link) => link.label),
                `${path}: unnamed link`,
            );

            for (const { href } of result.links) {
                const url = new URL(href);

                if (url.origin === base.origin && !url.hash) {
                    localLinks.add(url.pathname);
                }
            }

            const image = await command('Page.captureScreenshot', {
                format: 'jpeg',
                quality: 75,
                captureBeyondViewport: false,
            });
            const filename = `${path === '/' ? 'home' : path.slice(1).replaceAll('/', '-')}-${width}.jpg`;
            await writeFile(
                resolve(output, filename),
                Buffer.from(image.data, 'base64'),
            );
            report.pages.push({ ...result, capture: filename });
        }
    }

    // Only GET local destinations. External commerce, contact and domain services are never followed.
    for (const path of [...localLinks].sort()) {
        const response = await fetch(new URL(path, base), {
            redirect: 'manual',
        });
        assert.ok(
            response.status >= 200 && response.status < 400,
            `${path}: HTTP ${response.status}`,
        );
        report.links.push({ path, status: response.status });
        await response.body?.cancel();
    }

    await navigate('/shop');
    await evaluate('document.querySelector("#product-order").focus()');
    await key('Escape', 'Escape', 27);
    assert.equal(await evaluate('document.activeElement.id'), 'product-order');
    report.interactions.closedMenuEscapeRetainsFocus = true;
    await evaluate('document.querySelector(".public-menu-toggle").focus()');
    await key('Enter', 'Enter', 13);
    assert.equal(
        await evaluate(
            'document.querySelector(".public-menu-toggle").getAttribute("aria-expanded")',
        ),
        'true',
    );
    await key('Tab', 'Tab', 9);
    assert.equal(
        await evaluate(
            '!!document.activeElement.closest("#public-navigation")',
        ),
        true,
    );
    await key('Escape', 'Escape', 27);
    assert.equal(
        await evaluate('document.activeElement.className'),
        'public-menu-toggle',
    );
    assert.equal(
        await evaluate(
            'document.querySelector(".public-menu-toggle").getAttribute("aria-expanded")',
        ),
        'false',
    );
    report.interactions.menuKeyboard = true;
    await evaluate(
        'document.querySelector("#product-order").value = "name-desc"; document.querySelector("#product-order").dispatchEvent(new Event("change", {bubbles:true}))',
    );
    await pause(100);
    const titles = await evaluate(
        '[...document.querySelectorAll(".public-shop-card h2")].map(e => e.textContent.trim())',
    );
    assert.deepEqual(titles, [
        'Smart URL',
        'Sincronización',
        'Distribución VEVO',
    ]);
    report.interactions.shopDescendingOrder = titles;
    await navigate('/tus-primeros-pasos');
    assert.equal(
        await evaluate('document.querySelectorAll("details").length'),
        16,
    );

    for (let index = 0; index < 16; index++) {
        await evaluate(
            `document.querySelectorAll('details > summary')[${index}].focus()`,
        );

        if (
            !(await evaluate(
                `document.querySelectorAll('details')[${index}].open`,
            ))
        ) {
            await key('Enter', 'Enter', 13);
        }

        assert.equal(
            await evaluate('document.querySelectorAll("details[open]").length'),
            1,
        );
        assert.equal(
            await evaluate(
                'document.documentElement.scrollWidth <= innerWidth + 1',
            ),
            true,
        );
    }

    report.interactions.guideKeyboardPanels = 16;
    await navigate('/identidad-visual');
    await evaluate(
        'document.querySelector(".public-gallery-track").scrollIntoView({block:"center"})',
    );
    await evaluate(
        'document.querySelector(".public-gallery-controls button:last-child").focus()',
    );
    await key('Enter', 'Enter', 13);
    await waitFor(
        'document.querySelector(".public-gallery-track").scrollLeft > 0',
    );
    await evaluate(
        'document.querySelector(".public-gallery-controls button:first-child").focus()',
    );
    await key('Enter', 'Enter', 13);
    await waitFor(
        'document.querySelector(".public-gallery-track").scrollLeft <= 2',
    );
    report.interactions.galleryKeyboardWithReducedMotion = true;
    await navigate('/');
    await evaluate(`document.querySelector('a[href="/login"]').click()`);
    await waitFor(
        'location.pathname === "/login" && document.querySelector("#email") !== null',
    );
    assert.equal(
        await evaluate('document.body.classList.contains("public-body")'),
        false,
    );
    await evaluate(`document.querySelector('a[href="/"]').click()`);
    await waitFor(
        'location.pathname === "/" && document.body.classList.contains("public-body")',
    );
    assert.equal(
        await evaluate(
            'JSON.parse(document.getElementById("app").dataset.page).component',
        ),
        'public/Home',
    );
    assert.ok(
        (
            await evaluate('document.querySelector("link[rel=icon]").href')
        ).includes('/assets/ascanio/'),
    );
    report.interactions.publicLoginPublicRootViews = true;
    assert.deepEqual(errors, []);
    report.errors = errors;
    report.passed = true;
} catch (error) {
    report.passed = false;
    report.failure = error.message;

    throw error;
} finally {
    await writeFile(
        resolve(output, 'report.json'),
        JSON.stringify(report, null, 2) + '\n',
    );
    socket.close();
    await fetch(new URL(`/json/close/${target.id}`, debuggerUrl));
    console.log(
        JSON.stringify({
            passed: report.passed,
            pages: report.pages.length,
            links: report.links.length,
            failure: report.failure,
            report: resolve(output, 'report.json'),
        }),
    );
}
