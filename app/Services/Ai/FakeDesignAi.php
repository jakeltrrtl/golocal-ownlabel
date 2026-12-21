<?php

namespace App\Services\Ai;

use App\Contracts\DesignAi;
use App\Models\DesignConcept;
use App\Models\Project;
use App\Services\BriefPresenter;

/**
 * Offline stand-in for Claude (DESIGN_AI_DRIVER=fake): draws simple placeholder
 * artwork from the brief so the whole workflow can be demoed and tested for free.
 */
class FakeDesignAi implements DesignAi
{
    private const DIRECTIONS = [
        ['title' => 'Bold Shelf Stopper', 'palette' => [['name' => 'Signal red', 'hex' => '#D7263D'], ['name' => 'Ink', 'hex' => '#1B1B1E'], ['name' => 'Paper', 'hex' => '#F4F1EA']], 'typography' => "'Arial Black', Impact, sans-serif"],
        ['title' => 'Crafted Heritage', 'palette' => [['name' => 'Forest', 'hex' => '#1F4D3A'], ['name' => 'Brass', 'hex' => '#B08D57'], ['name' => 'Cream', 'hex' => '#F3EBDD']], 'typography' => "Georgia, 'Times New Roman', serif"],
        ['title' => 'Clean Modern', 'palette' => [['name' => 'Navy', 'hex' => '#14213D'], ['name' => 'Citrus', 'hex' => '#FCA311'], ['name' => 'White', 'hex' => '#FFFFFF']], 'typography' => "'Helvetica Neue', Arial, sans-serif"],
    ];

    public function __construct(private BriefPresenter $briefs) {}

    public function planConcepts(Project $project): array
    {
        $count = max(1, min(3, (int) config('ownlabel.ai.concept_count', 3)));

        return [
            'pack' => ['format' => 'bottle', 'description' => 'Standard pack for the category', 'label_width_mm' => 80, 'label_height_mm' => 100],
            'concepts' => array_map(fn (array $direction) => [
                ...$direction,
                'summary' => "A placeholder \"{$direction['title']}\" direction for {$project->name}. Switch DESIGN_AI_DRIVER to claude for real concepts.",
                'layout' => 'Product name across the upper third, claims along the base.',
                'imagery' => 'Simple geometric shapes.',
            ], array_slice(self::DIRECTIONS, 0, $count)),
            'model' => 'fake',
        ];
    }

    public function renderConcept(DesignConcept $concept): array
    {
        return [
            'label_svg' => $this->label($concept, $concept->title),
            'mockup_svg' => $this->mockup($concept),
            'notes' => 'Placeholder artwork generated without AI.',
            'model' => 'fake',
        ];
    }

    public function reviseConcept(DesignConcept $concept, string $message, array $history): array
    {
        $wantsChange = ! str_ends_with(trim($message), '?');

        return [
            'reply' => $wantsChange
                ? 'Done - I have made a new version with your note added to the label. (Fake AI driver: switch to Claude for real revisions.)'
                : 'Good question. The fake AI driver can only make placeholder changes; switch DESIGN_AI_DRIVER to claude for real answers.',
            'revised' => $wantsChange,
            'title' => $concept->title,
            'summary' => $concept->summary ?? '',
            'label_svg' => $wantsChange ? $this->label($concept, $concept->title, mb_strimwidth($message, 0, 40, '…')) : '',
            'mockup_svg' => $wantsChange ? $this->mockup($concept) : '',
            'model' => 'fake',
        ];
    }

    public function productionPack(DesignConcept $concept): array
    {
        $ref = e($concept->project->reference);

        return [
            'cutter_guide_svg' => <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="110mm" height="130mm" viewBox="0 0 110 130">
  <rect x="12" y="12" width="86" height="106" fill="none" stroke="#ED1C24" stroke-width="0.3" stroke-dasharray="2 1"/>
  <rect x="15" y="15" width="80" height="100" fill="none" stroke="#E6007E" stroke-width="0.3"/>
  <rect x="18" y="18" width="74" height="94" fill="none" stroke="#00AEEF" stroke-width="0.3" stroke-dasharray="2 1"/>
  <text x="55" y="8" font-size="4" text-anchor="middle" font-family="Arial, sans-serif">80 mm</text>
  <text x="55" y="126" font-size="3" text-anchor="middle" font-family="Arial, sans-serif">{$ref} - AI DRAFT - confirm against the printer's dieline</text>
</svg>
SVG,
            'print_spec' => [
                'summary' => 'Placeholder print specification (fake AI driver).',
                'trim_width_mm' => 80,
                'trim_height_mm' => 100,
                'bleed_mm' => 3,
                'safe_area_mm' => 3,
                'substrate' => 'White semi-gloss paper label',
                'print_process' => 'Flexographic, CMYK',
                'finishes' => ['Gloss varnish'],
                'colours' => array_map(fn (array $c) => ['name' => $c['name'], 'reference' => $c['hex'], 'usage' => 'Brand colour'], $concept->direction['palette'] ?? []),
                'barcode' => 'EAN-13 on the back label, 100% magnification',
                'mandatory_copy' => ['Ingredients', 'Allergens', 'Net quantity', 'Business name and address'],
                'artwork_checklist' => ['Outline all fonts', 'Images at 300 dpi', 'Check bleed'],
                'assumptions' => ['Label size assumed at 80 × 100 mm'],
            ],
            'model' => 'fake',
        ];
    }

    private function label(DesignConcept $concept, string $title, ?string $note = null): string
    {
        $palette = $concept->direction['palette'] ?? self::DIRECTIONS[0]['palette'];
        [$main, $accent, $paper] = [$palette[0]['hex'] ?? '#333', $palette[1]['hex'] ?? '#999', $palette[2]['hex'] ?? '#fff'];
        $font = e($concept->direction['typography'] ?? 'Arial, sans-serif');
        $name = e(mb_strimwidth($concept->project->name, 0, 24, '…'));
        $title = e($title);

        $logos = '';
        $x = 60;

        foreach ($this->briefs->claimAssets($concept->project, approvedOnly: true)->take(4) as $asset) {
            $logos .= "<image href=\"#asset-{$asset->id}\" x=\"{$x}\" y=\"820\" width=\"120\" height=\"120\" preserveAspectRatio=\"xMidYMid meet\"/>";
            $x += 140;
        }

        $noteText = $note !== null ? '<text x="400" y="700" font-size="34" fill="'.$paper.'" text-anchor="middle" font-family="'.$font.'">'.e($note).'</text>' : '';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 1000">
  <rect width="800" height="1000" fill="{$main}"/>
  <rect x="0" y="560" width="800" height="440" fill="{$accent}"/>
  <circle cx="400" cy="560" r="170" fill="{$paper}"/>
  <text x="400" y="230" font-size="86" font-weight="700" fill="{$paper}" text-anchor="middle" font-family="{$font}">{$name}</text>
  <text x="400" y="310" font-size="40" fill="{$paper}" text-anchor="middle" font-family="{$font}">{$title}</text>
  <text x="400" y="580" font-size="44" fill="{$main}" text-anchor="middle" font-family="{$font}">GO LOCAL</text>
  {$noteText}
  {$logos}
  <text x="740" y="960" font-size="30" fill="{$paper}" text-anchor="end" font-family="{$font}">500ml ℮</text>
</svg>
SVG;
    }

    private function mockup(DesignConcept $concept): string
    {
        return <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 1000">
  <defs>
    <linearGradient id="bg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f4f4f2"/><stop offset="1" stop-color="#dcdcd8"/></linearGradient>
    <linearGradient id="shine" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#000" stop-opacity="0.25"/><stop offset="0.3" stop-color="#fff" stop-opacity="0.25"/><stop offset="0.7" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity="0.3"/></linearGradient>
  </defs>
  <rect width="1000" height="1000" fill="url(#bg)"/>
  <ellipse cx="500" cy="930" rx="230" ry="26" fill="#000" opacity="0.18"/>
  <rect x="455" y="70" width="90" height="70" rx="10" fill="#2b2b2b"/>
  <path d="M440 140 h120 v80 q0 40 60 90 v600 q0 30 -30 30 h-240 q-30 0 -30 -30 v-600 q60 -50 60 -90z" fill="#3a5a40" opacity="0.92"/>
  <image href="#label-artwork" x="390" y="420" width="220" height="275" preserveAspectRatio="none"/>
  <rect x="380" y="310" width="240" height="620" rx="20" fill="url(#shine)"/>
</svg>
SVG;
    }
}
