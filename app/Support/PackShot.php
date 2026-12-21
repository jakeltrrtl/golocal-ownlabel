<?php

namespace App\Support;

use App\Models\DesignConcept;

/**
 * Draws the studio pack shot for a concept: a backdrop, the pack in its material,
 * and the label artwork wrapped onto it.
 *
 * The AI describes the pack's shape once, when it plans a set of concepts, and
 * this class does the rendering. That keeps every concept fast (the AI only
 * draws the label) and every pack shot consistent. When the AI's shape is missing
 * or unusable, a standard shape for the pack format is used instead.
 *
 * The canvas is 1000 × 1000 with the pack centred on x=500, standing on y=920.
 * body_box is the bounding box of the whole pack, closure included: it places the
 * ground shadow.
 * Shading is laid over the label as well as the pack, so the label looks wrapped on.
 */
class PackShot
{
    public const MATERIALS = ['glass', 'plastic', 'aluminium', 'board', 'film'];

    /** Standard shapes, used for the fake driver and when the AI's shape can't be used. */
    private const SHAPES = [
        'bottle' => [
            'material' => 'glass',
            'body_path' => 'M455 150 H545 V250 Q545 300 600 345 Q630 370 630 420 V895 Q630 920 605 920 H395 Q370 920 370 895 V420 Q370 370 400 345 Q455 300 455 250 Z',
            'closure_path' => 'M448 70 H552 Q560 70 560 78 V158 H440 V78 Q440 70 448 70 Z',
            'body_box' => ['x' => 370, 'y' => 150, 'width' => 260, 'height' => 770],
            'label_box' => ['x' => 385, 'y' => 470, 'width' => 230, 'height' => 330],
        ],
        'can' => [
            'material' => 'aluminium',
            'body_path' => 'M392 176 H608 Q628 178 630 200 V896 Q628 918 608 920 H392 Q372 918 370 896 V200 Q372 178 392 176 Z',
            'closure_path' => 'M392 150 H608 Q622 152 624 166 L618 180 H382 L376 166 Q378 152 392 150 Z',
            'body_box' => ['x' => 370, 'y' => 176, 'width' => 260, 'height' => 744],
            'label_box' => ['x' => 370, 'y' => 205, 'width' => 260, 'height' => 690],
        ],
        'jar' => [
            'material' => 'glass',
            'body_path' => 'M350 330 H650 Q690 330 690 380 V880 Q690 920 650 920 H350 Q310 920 310 880 V380 Q310 330 350 330 Z',
            'closure_path' => 'M330 240 H670 Q682 240 682 252 V330 H318 V252 Q318 240 330 240 Z',
            'body_box' => ['x' => 310, 'y' => 330, 'width' => 380, 'height' => 590],
            'label_box' => ['x' => 320, 'y' => 450, 'width' => 360, 'height' => 340],
        ],
        'box' => [
            'material' => 'board',
            'body_path' => 'M300 150 H700 V920 H300 Z',
            'closure_path' => '',
            'body_box' => ['x' => 300, 'y' => 150, 'width' => 400, 'height' => 770],
            'label_box' => ['x' => 300, 'y' => 150, 'width' => 400, 'height' => 770],
        ],
        'pouch' => [
            'material' => 'film',
            'body_path' => 'M325 170 H675 L688 840 Q690 920 610 920 H390 Q310 920 312 840 Z',
            'closure_path' => 'M325 150 H675 V200 H325 Z',
            'body_box' => ['x' => 310, 'y' => 150, 'width' => 380, 'height' => 770],
            'label_box' => ['x' => 335, 'y' => 230, 'width' => 330, 'height' => 600],
        ],
        'tube' => [
            'material' => 'plastic',
            'body_path' => 'M365 110 H635 L600 760 Q598 790 570 790 H430 Q402 790 400 760 Z',
            'closure_path' => 'M425 790 H575 V905 Q575 920 560 920 H440 Q425 920 425 905 Z',
            'body_box' => ['x' => 365, 'y' => 110, 'width' => 270, 'height' => 810],
            'label_box' => ['x' => 385, 'y' => 180, 'width' => 230, 'height' => 460],
        ],
        'tub' => [
            'material' => 'plastic',
            'body_path' => 'M290 520 H710 L675 900 Q673 920 653 920 H347 Q327 920 325 900 Z',
            'closure_path' => 'M280 470 H720 Q730 470 730 480 V525 H270 V480 Q270 470 280 470 Z',
            'body_box' => ['x' => 290, 'y' => 520, 'width' => 420, 'height' => 400],
            'label_box' => ['x' => 320, 'y' => 560, 'width' => 360, 'height' => 300],
        ],
        'sachet' => [
            'material' => 'film',
            'body_path' => 'M330 210 H670 V900 H330 Z',
            'closure_path' => 'M330 180 H670 V230 H330 Z',
            'body_box' => ['x' => 330, 'y' => 180, 'width' => 340, 'height' => 720],
            'label_box' => ['x' => 340, 'y' => 250, 'width' => 320, 'height' => 620],
        ],
    ];

    private const DEFAULT_COLOURS = [
        'glass' => '#cfd9d4',
        'plastic' => '#f1f1ef',
        'aluminium' => '#c5cad0',
        'board' => '#f2eee6',
        'film' => '#e8e8e6',
    ];

    /** Horizontal shading laid over the pack body: [offset, colour, opacity]. */
    private const SHADING = [
        'glass' => [[0, '#000', 0.30], [0.1, '#fff', 0.32], [0.2, '#fff', 0], [0.75, '#000', 0], [0.9, '#000', 0.25], [1, '#000', 0.42]],
        'plastic' => [[0, '#000', 0.18], [0.18, '#fff', 0.2], [0.42, '#fff', 0], [0.82, '#000', 0.1], [1, '#000', 0.26]],
        'aluminium' => [[0, '#000', 0.34], [0.1, '#fff', 0.45], [0.24, '#000', 0.06], [0.5, '#fff', 0.16], [0.76, '#000', 0.1], [0.9, '#fff', 0.3], [1, '#000', 0.36]],
        'board' => [[0, '#000', 0.12], [0.06, '#000', 0], [0.94, '#000', 0], [1, '#000', 0.16]],
        'film' => [[0, '#000', 0.2], [0.25, '#fff', 0.22], [0.45, '#fff', 0], [0.8, '#000', 0.08], [1, '#000', 0.24]],
    ];

    /**
     * The standard shape for a pack format.
     *
     * @return array{material: string, body_path: string, closure_path: string, body_box: array{x: int, y: int, width: int, height: int}, label_box: array{x: int, y: int, width: int, height: int}}
     */
    public static function standardShape(string $format): array
    {
        return self::SHAPES[$format] ?? self::SHAPES['bottle'];
    }

    public function forConcept(DesignConcept $concept): string
    {
        $direction = $concept->direction ?? [];
        [$labelWidth, $labelHeight] = $concept->labelSize();

        return $this->draw(
            $direction['pack'] ?? [],
            $labelWidth,
            $labelHeight,
            $direction['pack_colour'] ?? null,
            $direction['closure_colour'] ?? null,
        );
    }

    /**
     * @param  array<string, mixed>  $pack  the pack as planned: format, material and shape
     */
    public function draw(array $pack, int $labelWidth, int $labelHeight, ?string $bodyColour = null, ?string $closureColour = null): string
    {
        $shape = $this->shape($pack);
        $material = $shape['material'];
        $body = $shape['body_path'];
        $closure = $shape['closure_path'];
        $bodyBox = $shape['body_box'];
        $label = $this->fit($shape['label_box'], max(1, $labelWidth) / max(1, $labelHeight));

        $bodyFill = $this->colour($bodyColour) ?? self::DEFAULT_COLOURS[$material];
        // Pouch and sachet seals and carton flaps are the pack itself, not a cap.
        $closureFill = $this->colour($closureColour)
            ?? (in_array($material, ['film', 'board'], true) ? $bodyFill : '#2b2b2b');
        $bodyOpacity = $material === 'glass' ? '0.9' : '1';

        $shadowY = min(990, $bodyBox['y'] + $bodyBox['height'] + 4);
        $shadowRx = (int) round($bodyBox['width'] * 0.62);

        $shading = $this->gradient('shade', self::SHADING[$material]);
        $capShading = $this->gradient('cap', self::SHADING['plastic']);

        $closureSvg = $closure !== ''
            ? "<path d=\"{$closure}\" fill=\"{$closureFill}\"/><path d=\"{$closure}\" fill=\"url(#cap)\"/>"
            : '';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 1000">
<defs>
<linearGradient id="backdrop" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f5f5f3"/><stop offset="0.72" stop-color="#e6e5e1"/><stop offset="1" stop-color="#d9d8d3"/></linearGradient>
<radialGradient id="shadow"><stop offset="0" stop-color="#000" stop-opacity="0.32"/><stop offset="1" stop-color="#000" stop-opacity="0"/></radialGradient>
{$shading}{$capShading}
<clipPath id="body"><path d="{$body}"/></clipPath>
</defs>
<rect width="1000" height="1000" fill="url(#backdrop)"/>
<ellipse cx="500" cy="{$shadowY}" rx="{$shadowRx}" ry="26" fill="url(#shadow)"/>
<path d="{$body}" fill="{$bodyFill}" fill-opacity="{$bodyOpacity}"/>
<g clip-path="url(#body)"><image href="#label-artwork" x="{$label['x']}" y="{$label['y']}" width="{$label['width']}" height="{$label['height']}" preserveAspectRatio="none"/></g>
<path d="{$body}" fill="url(#shade)"/>
{$closureSvg}
</svg>
SVG;
    }

    /**
     * The AI's shape when it's usable, otherwise the standard one for the format.
     *
     * @param  array<string, mixed>  $pack
     * @return array{material: string, body_path: string, closure_path: string, body_box: array{x: int, y: int, width: int, height: int}, label_box: array{x: int, y: int, width: int, height: int}}
     */
    private function shape(array $pack): array
    {
        $standard = self::standardShape((string) ($pack['format'] ?? 'bottle'));
        $material = in_array($pack['material'] ?? null, self::MATERIALS, true) ? $pack['material'] : $standard['material'];

        $body = $this->path($pack['body_path'] ?? null);
        $bodyBox = $this->box($pack['body_box'] ?? null);
        $labelBox = $this->box($pack['label_box'] ?? null);

        if ($body === null || $body === '' || $bodyBox === null || $labelBox === null) {
            return [...$standard, 'material' => $material];
        }

        return [
            'material' => $material,
            'body_path' => $body,
            'closure_path' => $this->path($pack['closure_path'] ?? '') ?? '',
            'body_box' => $bodyBox,
            'label_box' => $labelBox,
        ];
    }

    /** Path data, or null when it isn't plain path data (no markup can get through). */
    private function path(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');

        if ($value === '') {
            return '';
        }

        if (strlen($value) > 6000 || ! preg_match('/^[Mm][MmLlHhVvCcSsQqTtAaZz0-9eE.,\s+-]*$/', $value)) {
            return null;
        }

        return $value;
    }

    /**
     * @return array{x: int, y: int, width: int, height: int}|null
     */
    private function box(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $box = [];

        foreach (['x', 'y', 'width', 'height'] as $key) {
            if (! is_numeric($value[$key] ?? null)) {
                return null;
            }

            $box[$key] = (int) round((float) $value[$key]);
        }

        $inside = $box['x'] >= 0 && $box['y'] >= 0 && $box['x'] + $box['width'] <= 1000 && $box['y'] + $box['height'] <= 1000;

        return $inside && $box['width'] >= 40 && $box['height'] >= 40 ? $box : null;
    }

    /**
     * The largest box with the label's proportions that fits inside the label area, centred.
     *
     * @param  array{x: int, y: int, width: int, height: int}  $area
     * @return array{x: float, y: float, width: float, height: float}
     */
    private function fit(array $area, float $ratio): array
    {
        $width = (float) $area['width'];
        $height = $width / $ratio;

        if ($height > $area['height']) {
            $height = (float) $area['height'];
            $width = $height * $ratio;
        }

        return [
            'x' => round($area['x'] + ($area['width'] - $width) / 2, 1),
            'y' => round($area['y'] + ($area['height'] - $height) / 2, 1),
            'width' => round($width, 1),
            'height' => round($height, 1),
        ];
    }

    private function colour(?string $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : null;
    }

    /**
     * @param  list<array{0: float|int, 1: string, 2: float|int}>  $stops
     */
    private function gradient(string $id, array $stops): string
    {
        $svg = "<linearGradient id=\"{$id}\" x1=\"0\" y1=\"0\" x2=\"1\" y2=\"0\">";

        foreach ($stops as [$offset, $colour, $opacity]) {
            $svg .= "<stop offset=\"{$offset}\" stop-color=\"{$colour}\" stop-opacity=\"{$opacity}\"/>";
        }

        return $svg.'</linearGradient>';
    }
}
