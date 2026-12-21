<?php

namespace App\Support;

use App\Models\DesignConcept;
use App\Models\MediaAsset;
use enshrined\svgSanitize\Sanitizer;
use InvalidArgumentException;

/**
 * Keeps generated and uploaded SVG safe to display.
 *
 * Artwork is stored sanitised and with placeholders: "#asset-{id}" for an approved
 * logo and "#label-artwork" for the label inside a mockup. Placeholders are swapped
 * for embedded data: URIs only when the image is served, so stored artwork stays small
 * (and cheap to send back to the AI for revisions).
 */
class SvgArtwork
{
    public function sanitize(string $svg): string
    {
        $svg = trim($svg);
        $svg = (string) preg_replace('/^```(?:svg|xml)?\s*/i', '', $svg);
        $svg = (string) preg_replace('/\s*```$/', '', $svg);

        $sanitizer = new Sanitizer;
        $sanitizer->removeRemoteReferences(true);
        $sanitizer->removeXMLTag(true);

        $clean = $sanitizer->sanitize($svg);

        if (! is_string($clean) || ! str_contains($clean, '<svg')) {
            throw new InvalidArgumentException('The artwork is not valid SVG.');
        }

        return $clean;
    }

    /**
     * Swap "#asset-{id}" placeholders for the approved asset's file. Unknown or
     * unapproved assets are blanked rather than embedded.
     */
    public function embedAssets(string $svg): string
    {
        preg_match_all('/href="#asset-(\d+)"/', $svg, $matches);

        $ids = array_unique(array_map('intval', $matches[1]));

        if ($ids === []) {
            return $svg;
        }

        $assets = MediaAsset::query()->approved()->whereIn('id', $ids)->get()->keyBy('id');

        return (string) preg_replace_callback('/href="#asset-(\d+)"/', function (array $match) use ($assets) {
            $asset = $assets->get((int) $match[1]);

            return 'href="'.($asset?->toDataUri() ?? '').'"';
        }, $svg);
    }

    public function renderLabel(DesignConcept $concept): string
    {
        return $this->embedAssets((string) $concept->label_svg);
    }

    public function renderMockup(DesignConcept $concept): string
    {
        $label = 'data:image/svg+xml;base64,'.base64_encode($this->renderLabel($concept));

        return str_replace('href="#label-artwork"', 'href="'.$label.'"', $this->embedAssets((string) $concept->mockup_svg));
    }
}
