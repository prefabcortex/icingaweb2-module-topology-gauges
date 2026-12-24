const { test, expect } = require('@playwright/test');
const { draw, element, frame, colors, picture, planColor } = require(process.env.TOPOLOGY + '/plan');

// How gauges.js draws the gauges, on the test page of the Topology module:
// ../icingaweb2-module-topology/frontend.sh --extension .

const at = (x, y) => ({ x, y });
const gauge = (id, kind, content, more = {}) => element(id, {
  label: '', type: 'topologygauges-' + kind, content, sized: true, ...more
});
const full = { text: '890', unit: 'Mbit', name: 'down', level: 'warning', part: 0.89, min: '0', max: '1000', zones: [[0.8, 0.95, 'warning'], [0.95, 1, 'critical']] };
const size = (page, id) => page.evaluate(id => [cy.getElementById(id).width(), cy.getElementById(id).height()], id);
// A color of the theme as the canvas has it: 0xAABBGGRR
const pixel = async (page, name) => {
  const [r, g, b] = (await planColor(page, name)).match(/\d+/g).map(Number);

  return (0xff000000 | (b << 16) | (g << 8) | r) >>> 0;
};
// The colors in a part of an element, fx and fy from 0 to 1
const inside = async (page, id, fx, fy, w = 4, h = 4) => {
  const box = await frame(page, id);

  return new Set(await colors(page, { left: box.left + box.width * fx, top: box.top + box.height * fy, width: w, height: h }));
};
const errors = page => {
  const all = [];
  page.on('console', message => message.type() === 'error' && all.push(message.text()));
  page.on('pageerror', error => all.push(error.message));

  return all;
};

test('each gauge has its size and keeps the size the user gave it, not below its least', async ({ page }) => {
  await draw(page, [gauge(1, 'number', full), gauge(2, 'bar', full), gauge(3, 'dial', full), gauge(4, 'dial', full), gauge(5, 'bar', full)], {
    positions: {
      'element:1': at(100, 100), 'element:2': at(350, 100), 'element:3': at(600, 100), 'element:4': at(100, 400),
      'element:4:size': at(300, 220), 'element:5': at(500, 400), 'element:5:size': at(40, 20)
    }
  });

  expect(await size(page, 'element:1')).toEqual([150, 80]);
  expect(await size(page, 'element:2')).toEqual([200, 72]);
  expect(await size(page, 'element:3')).toEqual([170, 124]);
  expect(await size(page, 'element:4')).toEqual([300, 220]);
  expect(await size(page, 'element:5')).toEqual([120, 50]);
});

test('a bar is filled by its part in the color of its level', async ({ page }) => {
  await draw(page, [gauge(1, 'bar', { ...full, part: 0.5, zones: [] }), gauge(2, 'bar', { ...full, level: 'critical', part: 1 })], {
    positions: { 'element:1': at(150, 100), 'element:2': at(450, 100) }
  });
  const [warning, critical] = [await pixel(page, 'warning'), await pixel(page, 'critical')];

  // The bar is 30 below the top, from 10 to 190 of 200
  expect(await inside(page, 'element:1', 0.2, 0.5)).toEqual(new Set([warning]));
  expect(await inside(page, 'element:1', 0.8, 0.5)).not.toContain(warning);
  expect(await inside(page, 'element:2', 0.8, 0.5)).toEqual(new Set([critical]));
});

test('a dial is filled from the left by its part', async ({ page }) => {
  await draw(page, [gauge(1, 'dial', { ...full, level: 'ok', part: 0.5, zones: [] })], { positions: { 'element:1': at(200, 200), 'element:1:size': at(340, 248) } });
  const ok = await pixel(page, 'ok');
  const box = await frame(page, 'element:1');
  const all = new Set(await colors(page, box));
  const left = new Set(await colors(page, { ...box, width: box.width * 0.45 }));
  const right = new Set(await colors(page, { ...box, left: box.left + box.width * 0.55, width: box.width * 0.45 }));

  expect(all).toContain(ok);
  expect(left).toContain(ok);
  expect(right).not.toContain(ok);
});

test('a number that is fine is written like text, a problem in its color', async ({ page }) => {
  await draw(page, [gauge(1, 'number', { ...full, level: 'ok' }), gauge(2, 'number', { ...full, level: 'critical' })], {
    positions: { 'element:1': at(150, 100), 'element:2': at(450, 100) }
  });
  const critical = await pixel(page, 'critical');
  const number = async id => {
    const box = await frame(page, id);

    return new Set(await colors(page, { left: box.left + 8, top: box.top + box.height * 0.3, width: box.width * 0.5, height: box.height * 0.45 }));
  };

  expect(await number('element:1')).not.toContain(critical);
  expect(await number('element:2')).toContain(critical);
});

test('a gauge without value, without scale or with content that is not what it expects is still drawn', async ({ page }) => {
  const logged = errors(page);
  const odd = [
    { empty: true }, { missing: true }, {}, { text: '5', level: 'none' }, { text: '5', level: 'bogus', part: 'x', zones: 'no' },
    { text: '9'.repeat(40), unit: 'u'.repeat(40), level: 'ok', part: 7, min: '-1e9', max: '1e99', zones: [[2, 9, 'x'], [-1, 0.1, 'critical']] },
    { text: '<img src=x onerror=alert(1)>', unit: '<b>', name: '<script>alert(1)</script>', level: 'ok', part: 0.3 }
  ];
  const items = odd.flatMap((content, i) => ['number', 'bar', 'dial'].map((kind, k) => gauge(i * 3 + k + 1, kind, content, {
    label: i === 5 ? 'A label that is much too long for a small gauge like this one' : ''
  })));
  const positions = Object.fromEntries(items.map((item, i) => [item.data.id, at(120 + (i % 3) * 230, 80 + Math.floor(i / 3) * 150)]));
  await draw(page, items, { positions });

  // None fell back to the box of a type whose script failed
  for (const item of items) {
    expect((await size(page, item.data.id))[0], item.data.id).toBeGreaterThanOrEqual(90);
  }

  expect(await page.locator('img, b').count()).toBe(0);
  expect(logged).toEqual([]);
});

test('the gauges are in the picture of the plan', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01' })], { positions: { 'element:1': at(0, 0) } });
  const plain = await picture(page);
  await draw(page, [element(1, { label: 'web01' }), gauge(2, 'dial', full)], {
    positions: { 'element:1': at(0, 0), 'element:2': at(0, 200) }
  });
  const withDial = await picture(page);

  expect(withDial.height).toBeGreaterThan(plain.height);
  expect(withDial.colors).toBeGreaterThan(plain.colors);
});
