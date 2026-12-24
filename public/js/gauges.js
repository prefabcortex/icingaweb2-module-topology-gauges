/**
 * What a gauge shows, see Face.php: the numbers are written and placed on the server
 *
 * @typedef {{empty?: boolean, missing?: boolean, text?: string, unit?: string, name?: string, level?: string,
 *     part?: number, min?: string, max?: string, zones?: Array<[number, number, string]>}} Face
 *
 * What is drawn of it: the label, the number and its color
 *
 * @typedef {{label: string, text: string, unit: string, color: string, known: boolean, face: Face}} Shown
 *
 * @typedef {{w: number, h: number}} Size
 */

define(function () {

    "use strict";

    // The room between the frame and what is in it
    const PAD = 10;

    // The colors of the levels, as the theme has them. A gauge without level is blue.
    /** @type {Object<string, string>} */
    const COLORS = {
        ok: 'ok', warning: 'warning', critical: 'critical', unknown: 'unknown', pending: 'pending', none: 'blue'
    };

    /** @type {TopologyTextStyle} */
    const SMALL = { size: 11, color: 'text-light' };

    // How big each gauge is before the user sizes it, and how small it can get
    const SIZES = {
        number: { width: 150, height: 80, least: [90, 54] },
        bar: { width: 200, height: 72, least: [120, 50] },
        dial: { width: 170, height: 124, least: [110, 90] }
    };

    /**
     * @param {TopologyElement} element
     * @return {Shown}
     */
    function shown(element)
    {
        /** @type {Face} */
        const face = element.content;
        const known = typeof face.text === 'string';

        return {
            label: element.label || face.name || '',
            // Nothing chosen, no such value now, or one the user may not see
            text: known ? String(face.text) : '–',
            unit: known ? String(face.unit ?? '') : '',
            color: known ? COLORS[face.level ?? ''] ?? COLORS.none : 'text-light',
            known,
            face
        };
    }

    /**
     * The number with its unit behind it, as big as fits
     *
     * @param {TopologyTools} tools
     * @param {Shown} gauge
     * @param {number} width
     * @param {number} most The size of the number at most
     * @return {{size: number, small: number, width: number, gap: number}}
     */
    function figure(tools, gauge, width, most)
    {
        for (let size = Math.max(12, Math.round(most)); ; size -= 2) {
            const small = Math.max(10, Math.round(size * 0.45));
            const gap = gauge.unit ? Math.round(size * 0.2) : 0;
            const total = tools.width(gauge.text, { size, bold: true }) + gap
                + (gauge.unit ? tools.width(gauge.unit, { size: small }) : 0);
            if (total <= width || size <= 12) {
                return { size, small, width: total, gap };
            }
        }
    }

    /**
     * Draws the number and its unit on one line, from x on
     *
     * @param {CanvasRenderingContext2D} ctx
     * @param {TopologyTools} tools
     * @param {Shown} gauge
     * @param {{size: number, small: number, gap: number}} sizes
     * @param {number} x
     * @param {number} y The top of the line of the number
     * @param {string} color Of the number
     */
    function write(ctx, tools, gauge, sizes, x, y, color)
    {
        const { size, small, gap } = sizes;
        tools.text(ctx, gauge.text, x, y, { size, bold: true, color });
        if (gauge.unit) {
            // On the same base line as the number
            const lower = (tools.lineHeight(size) - tools.lineHeight(small)) * 0.72;
            tools.text(
                ctx, gauge.unit, x + tools.width(gauge.text, { size, bold: true }) + gap, y + lower,
                { size: small, color: 'text-light' }
            );
        }
    }

    // Where the check warns and where it is critical, each as from, to (0 to 1) and its level
    /** @param {Face} face */
    const zones = face => (Array.isArray(face.zones) ? face.zones.filter(zone => Array.isArray(zone)) : []);

    // A number that is fine is written like any text, only a problem is colored
    /** @param {Shown} gauge */
    const ink = gauge => (['warning', 'critical', 'unknown'].includes(gauge.face.level ?? '') || ! gauge.known
        ? gauge.color
        : 'text');

    /**
     * A big number with its unit, its label above and a line in its color below
     *
     * @param {CanvasRenderingContext2D} ctx
     * @param {Size} size
     * @param {Shown} gauge
     * @param {TopologyTools} tools
     */
    function number(ctx, { w, h }, gauge, tools)
    {
        const inner = w - 2 * PAD;
        const top = gauge.label ? PAD + tools.lineHeight(SMALL.size) : PAD;
        const room = h - top - PAD - 4;
        const sizes = figure(tools, gauge, inner, Math.min(72, room * 0.8));
        if (gauge.label) {
            tools.text(ctx, tools.fit(gauge.label, inner, SMALL), PAD, PAD - 2, SMALL);
        }

        write(ctx, tools, gauge, sizes, PAD, top + Math.max(0, (room - tools.lineHeight(sizes.size)) / 2), ink(gauge));
        if (gauge.known) {
            tools.bar(ctx, PAD, h - PAD - 1, inner, 3, 1, { color: gauge.color });
        }
    }

    /**
     * A bar from the minimum to the maximum, the label and the number above it, the thresholds below
     *
     * @param {CanvasRenderingContext2D} ctx
     * @param {Size} size
     * @param {Shown} gauge
     * @param {TopologyTools} tools
     */
    function bar(ctx, { w, h }, gauge, tools)
    {
        const inner = w - 2 * PAD;
        const { face } = gauge;
        const sizes = figure(tools, gauge, inner * 0.6, 14);
        write(ctx, tools, gauge, sizes, w - PAD - sizes.width, PAD - 3, ink(gauge));
        if (gauge.label) {
            tools.text(ctx, tools.fit(gauge.label, inner - sizes.width - 8, SMALL), PAD, PAD - 1, SMALL);
        }

        const ends = h >= 68 && face.max !== undefined;
        const y = PAD + 20;
        const thick = Math.max(6, Math.min(26, h - y - (ends ? 24 : 14)));
        tools.bar(ctx, PAD, y, inner, thick, face.part ?? 0, { color: gauge.color });
        for (const [from, to, level] of zones(face)) {
            ctx.fillStyle = tools.color(COLORS[level] ?? 'line');
            ctx.fillRect(PAD + from * inner, y + thick + 3, (to - from) * inner, 2);
        }

        if (ends) {
            tools.text(ctx, String(face.min ?? ''), PAD, y + thick + 7, SMALL);
            tools.text(ctx, String(face.max), w - PAD, y + thick + 7, { ...SMALL, align: 'end' });
        }
    }

    /**
     * Half a ring from the minimum to the maximum with the number in it, the thresholds around it
     *
     * @param {CanvasRenderingContext2D} ctx
     * @param {Size} size
     * @param {Shown} gauge
     * @param {TopologyTools} tools
     */
    function dial(ctx, { w, h }, gauge, tools)
    {
        const { face } = gauge;
        const top = PAD + (gauge.label ? tools.lineHeight(SMALL.size) + 2 : 0) + 4;
        const below = face.max === undefined ? PAD : PAD + tools.lineHeight(SMALL.size);
        // The ring is as thick as a fifth of its radius, half of that is outside the radius
        const radius = Math.max(10, Math.min((w - 2 * PAD - 8) / 2.2, (h - top - below) / 1.1));
        const thick = Math.max(5, Math.min(18, radius * 0.2));
        const [x, y] = [w / 2, top + radius + thick / 2];
        if (gauge.label) {
            tools.text(ctx, tools.fit(gauge.label, w - 2 * PAD, SMALL), x, PAD - 2, { ...SMALL, align: 'center' });
        }

        tools.arc(ctx, x, y, radius, Math.PI, 2 * Math.PI, { color: 'track', width: thick });
        if (face.part) {
            tools.arc(ctx, x, y, radius, Math.PI, Math.PI * (1 + face.part), { color: gauge.color, width: thick });
        }

        for (const [from, to, level] of zones(face)) {
            tools.arc(ctx, x, y, radius + thick / 2 + 3, Math.PI * (1 + from), Math.PI * (1 + to), {
                color: COLORS[level] ?? 'line', width: 2, cap: 'butt'
            });
        }

        const sizes = figure(tools, gauge, (radius - thick) * 1.7, radius * 0.5);
        write(ctx, tools, gauge, sizes, x - sizes.width / 2, y - tools.lineHeight(sizes.size) + 2, ink(gauge));
        if (face.max !== undefined) {
            tools.text(ctx, String(face.min ?? ''), x - radius, y + thick / 2 + 3, { ...SMALL, align: 'center' });
            tools.text(ctx, String(face.max), x + radius, y + thick / 2 + 3, { ...SMALL, align: 'center' });
        }
    }

    /**
     * @param {{width: number, height: number, least: number[]}} sizes
     * @param {(ctx: CanvasRenderingContext2D, size: Size, gauge: Shown, tools: TopologyTools) => void} draw
     * @return {TopologyElementType}
     */
    const type = (sizes, draw) => ({
        size: element => ({
            width: Math.max(sizes.least[0], element.width ?? sizes.width),
            height: Math.max(sizes.least[1], element.height ?? sizes.height)
        }),
        paint: (ctx, { w, h }, element, tools) => draw(ctx, { w, h }, shown(element), tools)
    });

    /** @param {TopologyExtension} topology */
    return function (topology) {
        topology.type('number', type(SIZES.number, number));
        topology.type('bar', type(SIZES.bar, bar));
        topology.type('dial', type(SIZES.dial, dial));
    };
});
