<?php

namespace App\Services\Ai;

use App\Contracts\DesignAi;
use App\Enums\MediaCategory;
use App\Models\DesignConcept;
use App\Models\MediaAsset;
use App\Models\Project;
use App\Services\BriefPresenter;
use App\Support\ImageForAi;
use Illuminate\Support\Collection;

/**
 * Claude as the design studio. Claude reads the brief and example product photos,
 * then writes vector artwork (SVG): label designs, product mockups and cutter guides.
 */
class ClaudeDesignAi implements DesignAi
{
    private const SYSTEM = <<<'PROMPT'
You are the senior packaging designer for Go Local Wholesale, a UK wholesaler that creates own-label products (spirits, soft drinks, household and grocery lines) sold through independent convenience retailers. You turn briefs into shelf-ready front-of-pack artwork.

How you work
- Ground every decision in the brief: the product, the target shopper, price positioning, the shelf it competes on and any example products supplied. Example product photos are references for category cues and quality level; never copy another brand's name, logo, character or distinctive trade dress.
- Designs must read at a glance from two metres on a crowded convenience-store shelf: one clear hero element, a confident product name, an obvious variant or flavour cue.
- You design the front of pack only. Back-of-pack legal copy (ingredients, nutrition, allergens, address) is handled by the quality-control partner, MNGP, so do not invent it. Do include front-of-pack essentials where they apply: product name and descriptor, net quantity with the ℮ mark, and ABV for alcoholic drinks. Use the brief's values; if one is missing, use a sensible placeholder and say so in your notes.
- Use only the approved logos you are given, placed the way you are told. Never draw your own version of a certification or claim mark (vegan, halal, organic, recycling and similar marks are legally controlled).

Craft rules for SVG artwork
- Output one self-contained <svg> element with xmlns="http://www.w3.org/2000/svg" and exactly the viewBox you are given. No XML declaration, no comments, no markdown fences.
- Vector shapes and <text> only. Use web-safe font stacks such as "Georgia, 'Times New Roman', serif", "'Helvetica Neue', Arial, sans-serif" or "'Arial Black', Impact, sans-serif". No @font-face, no external URLs, no <script>, no <foreignObject>, no event attributes, and no raster images other than the placeholders described below.
- Place an approved logo with <image href="#asset-ID" x="…" y="…" width="…" height="…" preserveAspectRatio="xMidYMid meet"/>, using the ID you were given. The app swaps the placeholder for the real file. Keep each logo at least 8 mm wide with clear space around it.
- Keep important text at least 3 mm inside the label edge, and keep small print at least 2 mm cap height.
- Use at most two typefaces and a deliberate palette. Avoid the generic look: no rainbow or neon gradient backgrounds unless the brief asks for them, no centred-everything layout with a single sans-serif, no clip-art fruit or bubbles, no lorem ipsum, no drop shadows on text, and no fake gold foil by default.
PROMPT;

    public function __construct(
        private ClaudeClient $claude,
        private BriefPresenter $briefs,
    ) {}

    public function planConcepts(Project $project): array
    {
        $count = max(1, min(5, (int) config('ownlabel.ai.concept_count', 3)));

        $content = [
            ...$this->exampleImages($project),
            ['type' => 'text', 'text' => $this->briefBlock($project)."\n\n".$this->logoBlock($project)."\n\n".<<<TASK
Propose {$count} distinct creative directions for this product's front-of-pack design. Make them genuinely different from each other (tone, hierarchy, colour and typography), and make each one a credible answer to the brief. For each, explain in two or three sentences why it will work for this shopper and shelf.

Also decide the pack: its format, a one-line description (size, material, closure), and the size in millimetres of the front-of-pack artwork panel, meaning the part of the label seen face-on. Use the brief's pack size and format where given, otherwise standard dimensions for the category.
TASK],
        ];

        $schema = $this->object([
            'pack' => $this->object([
                'format' => ['type' => 'string', 'enum' => ['bottle', 'can', 'jar', 'box', 'pouch', 'tube', 'sachet', 'tub', 'other']],
                'description' => ['type' => 'string'],
                'label_width_mm' => ['type' => 'number'],
                'label_height_mm' => ['type' => 'number'],
            ]),
            'concepts' => [
                'type' => 'array',
                'items' => $this->object([
                    'title' => ['type' => 'string'],
                    'summary' => ['type' => 'string'],
                    'palette' => [
                        'type' => 'array',
                        'items' => $this->object(['name' => ['type' => 'string'], 'hex' => ['type' => 'string']]),
                    ],
                    'typography' => ['type' => 'string'],
                    'layout' => ['type' => 'string'],
                    'imagery' => ['type' => 'string'],
                ]),
            ],
        ]);

        $result = $this->claude->structured(self::SYSTEM, $content, $schema, (string) config('ownlabel.ai.effort'), 32000);
        $data = $result['data'];

        if (! isset($data['pack'], $data['concepts']) || ! is_array($data['concepts']) || $data['concepts'] === []) {
            throw new AiException('The AI did not return any design directions. Please try again.');
        }

        return [
            'pack' => $data['pack'],
            'concepts' => array_slice(array_values($data['concepts']), 0, $count),
            'model' => $result['model'],
        ];
    }

    public function renderConcept(DesignConcept $concept): array
    {
        $project = $concept->project;
        [$width, $height] = $this->labelSize($concept);

        $content = [
            ...$this->exampleImages($project),
            ['type' => 'text', 'text' => implode("\n\n", [
                $this->briefBlock($project),
                $this->packBlock($concept),
                $this->directionBlock($concept),
                $this->logoBlock($project),
                <<<TASK
Design this direction. Return:

1. label_svg: the flat front-of-pack artwork with viewBox="0 0 {$width} {$height}" (1 unit = 0.1 mm). The artwork fills the whole canvas and runs to the edges.

2. mockup_svg: a studio product shot of the pack seen face-on, with viewBox="0 0 1000 1000". Draw a soft backdrop, a subtle ground shadow, and the pack's silhouette with realistic material shading (glass, aluminium, plastic or board as appropriate) including any cap or closure. Place the label artwork exactly once with <image href="#label-artwork" x="…" y="…" width="…" height="…" preserveAspectRatio="none"/> where the label sits on the pack, keeping the label's {$width}:{$height} proportions. Then lay low-opacity highlight and shadow gradients over the label area so it looks wrapped onto the pack. Do not redraw any label artwork in the mockup.

3. notes: two to four sentences for the team: the key decisions, and any placeholder values (net quantity, ABV, flavour name) that need confirming.
TASK,
            ])],
        ];

        $schema = $this->object([
            'label_svg' => ['type' => 'string'],
            'mockup_svg' => ['type' => 'string'],
            'notes' => ['type' => 'string'],
        ]);

        $result = $this->claude->structured(self::SYSTEM, $content, $schema, (string) config('ownlabel.ai.effort'));

        return [...$this->requireStrings($result['data'], ['label_svg', 'mockup_svg', 'notes']), 'model' => $result['model']];
    }

    public function reviseConcept(DesignConcept $concept, string $message, array $history): array
    {
        $project = $concept->project;
        [$width, $height] = $this->labelSize($concept);

        $conversation = collect($history)
            ->map(fn (array $turn) => ($turn['role'] === 'assistant' ? 'You' : 'Team').': '.$turn['content'])
            ->implode("\n");

        $content = [[
            'type' => 'text',
            'text' => implode("\n\n", array_filter([
                $this->briefBlock($project),
                $this->packBlock($concept),
                $this->logoBlock($project),
                "<current_design title=\"{$this->escape($concept->title)}\" version=\"{$concept->version}\">\n<summary>{$concept->summary}</summary>\n<label_svg>\n{$concept->label_svg}\n</label_svg>\n<mockup_svg>\n{$concept->mockup_svg}\n</mockup_svg>\n</current_design>",
                $conversation !== '' ? "<conversation>\n{$conversation}\n</conversation>" : null,
                "Latest message from the team:\n{$message}",
                <<<TASK
Reply to the latest message. If it asks for a change to the design, make the change and return the complete updated label_svg (viewBox="0 0 {$width} {$height}") and mockup_svg (viewBox="0 0 1000 1000", label placed with href="#label-artwork"), following the same rules, with revised set to true and an updated title and summary. Keep everything the team didn't ask to change.

If the message is a question or doesn't need a visual change, answer it with revised set to false and label_svg and mockup_svg as empty strings, keeping the current title and summary.

Keep the reply under 120 words and say plainly what you changed.
TASK,
            ])),
        ]];

        $schema = $this->object([
            'reply' => ['type' => 'string'],
            'revised' => ['type' => 'boolean'],
            'title' => ['type' => 'string'],
            'summary' => ['type' => 'string'],
            'label_svg' => ['type' => 'string'],
            'mockup_svg' => ['type' => 'string'],
        ]);

        $result = $this->claude->structured(self::SYSTEM, $content, $schema, (string) config('ownlabel.ai.chat_effort'));
        $data = $result['data'];

        $revised = (bool) ($data['revised'] ?? false) && trim((string) ($data['label_svg'] ?? '')) !== '';

        return [
            'reply' => (string) ($data['reply'] ?? ''),
            'revised' => $revised,
            'title' => (string) ($data['title'] ?? $concept->title),
            'summary' => (string) ($data['summary'] ?? $concept->summary),
            'label_svg' => $revised ? (string) $data['label_svg'] : '',
            'mockup_svg' => $revised ? (string) ($data['mockup_svg'] ?? '') : '',
            'model' => $result['model'],
        ];
    }

    public function productionPack(DesignConcept $concept): array
    {
        $project = $concept->project;

        $content = [[
            'type' => 'text',
            'text' => implode("\n\n", [
                $this->briefBlock($project),
                $this->packBlock($concept),
                "<approved_design title=\"{$this->escape($concept->title)}\">\n<label_svg>\n{$concept->label_svg}\n</label_svg>\n</approved_design>",
                <<<TASK
Draft the production pack that the printer and MNGP will check against this approved design.

1. cutter_guide_svg: a technical cutter guide (dieline) for the full label or carton of this pack, not just the front panel. Draw it at 1 unit = 1 mm, with width and height attributes in mm (for example width="230mm") and a matching viewBox that leaves a 15 mm margin for annotations. Show the cut line (solid, stroke #E6007E, 0.3 wide), bleed 3 mm outside the cut (dashed, #ED1C24), safe area 3 mm inside the cut (dashed, #00AEEF), folds or creases if any (dashed, #00A651), glue or overlap areas (light hatching), dimension lines with measurements in mm, a small legend, and a title block with the reference "{$project->reference}", the product name, the pack format and the words "AI DRAFT - confirm against the printer's dieline". Technical drawing only, no artwork.

2. print_spec: the print specification. Base every number on the brief and the pack format. List anything you had to assume in assumptions, and list the mandatory on-pack information that MNGP must supply or confirm in mandatory_copy.
TASK,
            ]),
        ]];

        $schema = $this->object([
            'cutter_guide_svg' => ['type' => 'string'],
            'print_spec' => $this->object([
                'summary' => ['type' => 'string'],
                'trim_width_mm' => ['type' => 'number'],
                'trim_height_mm' => ['type' => 'number'],
                'bleed_mm' => ['type' => 'number'],
                'safe_area_mm' => ['type' => 'number'],
                'substrate' => ['type' => 'string'],
                'print_process' => ['type' => 'string'],
                'finishes' => ['type' => 'array', 'items' => ['type' => 'string']],
                'colours' => [
                    'type' => 'array',
                    'items' => $this->object([
                        'name' => ['type' => 'string'],
                        'reference' => ['type' => 'string'],
                        'usage' => ['type' => 'string'],
                    ]),
                ],
                'barcode' => ['type' => 'string'],
                'mandatory_copy' => ['type' => 'array', 'items' => ['type' => 'string']],
                'artwork_checklist' => ['type' => 'array', 'items' => ['type' => 'string']],
                'assumptions' => ['type' => 'array', 'items' => ['type' => 'string']],
            ]),
        ]);

        $result = $this->claude->structured(self::SYSTEM, $content, $schema, (string) config('ownlabel.ai.effort'));
        $data = $result['data'];

        if (! is_string($data['cutter_guide_svg'] ?? null) || ! is_array($data['print_spec'] ?? null)) {
            throw new AiException('The AI did not return a complete production pack. Please try again.');
        }

        return ['cutter_guide_svg' => $data['cutter_guide_svg'], 'print_spec' => $data['print_spec'], 'model' => $result['model']];
    }

    private function briefBlock(Project $project): string
    {
        $lines = collect($this->briefs->forAi($project))
            ->map(fn (array $line) => '- '.$line['label'].': '.$line['value'])
            ->implode("\n");

        return "<brief project=\"{$this->escape($project->name)}\" reference=\"{$project->reference}\">\n{$lines}\n</brief>";
    }

    private function packBlock(DesignConcept $concept): string
    {
        $pack = $concept->direction['pack'] ?? [];
        [$width, $height] = $this->labelSize($concept);

        return sprintf(
            '<pack format="%s">%s. Front-of-pack artwork panel: %s × %s mm (viewBox %d × %d).</pack>',
            $pack['format'] ?? 'other',
            $pack['description'] ?? 'Pack as described in the brief',
            $pack['label_width_mm'] ?? $width / 10,
            $pack['label_height_mm'] ?? $height / 10,
            $width,
            $height,
        );
    }

    private function directionBlock(DesignConcept $concept): string
    {
        $direction = $concept->direction ?? [];
        $palette = collect($direction['palette'] ?? [])
            ->map(fn (array $colour) => ($colour['name'] ?? '').' '.($colour['hex'] ?? ''))
            ->implode(', ');

        return implode("\n", [
            "<direction title=\"{$this->escape($concept->title)}\">",
            'Why: '.$concept->summary,
            'Palette: '.$palette,
            'Typography: '.($direction['typography'] ?? ''),
            'Layout: '.($direction['layout'] ?? ''),
            'Imagery: '.($direction['imagery'] ?? ''),
            '</direction>',
        ]);
    }

    private function logoBlock(Project $project): string
    {
        $required = $this->briefs->claimAssets($project, approvedOnly: true);
        $brand = MediaAsset::query()->approved()->where('category', MediaCategory::Logo)->whereNotIn('id', $required->keys())->get();

        $describe = fn (Collection $assets) => $assets
            ->map(fn (MediaAsset $asset) => "- #asset-{$asset->id}: {$asset->name} ({$asset->category->label()})".($asset->description ? " - {$asset->description}" : ''))
            ->implode("\n");

        $parts = [];

        if ($required->isNotEmpty()) {
            $parts[] = "Approved logos the brief requires on the front of pack:\n".$describe($required);
        }

        if ($brand->isNotEmpty()) {
            $parts[] = "Approved Go Local brand logos you may use if they suit the design:\n".$describe($brand);
        }

        return $parts === [] ? 'No logos are required for this pack.' : implode("\n\n", $parts);
    }

    /**
     * Example product photos and PDFs uploaded with the brief.
     *
     * @return list<array<string, mixed>>
     */
    private function exampleImages(Project $project): array
    {
        $blocks = [];

        foreach ($this->briefs->briefFiles($project)->flatten() as $attachment) {
            if (count($blocks) >= 8) {
                break;
            }

            if ($attachment->mime_type === 'application/pdf' && $attachment->size < 15_000_000) {
                $blocks[] = ['type' => 'document', 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode($attachment->contents())], 'title' => $attachment->original_name];

                continue;
            }

            $image = ImageForAi::prepare($attachment->contents(), $attachment->mime_type);

            if ($image !== null) {
                $blocks[] = ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $image['media_type'], 'data' => $image['data']]];
            }
        }

        if ($blocks !== []) {
            $blocks[] = ['type' => 'text', 'text' => 'The files above are example products and references supplied with the brief.'];
        }

        return $blocks;
    }

    /**
     * Label viewBox size in 0.1 mm units.
     *
     * @return array{0: int, 1: int}
     */
    private function labelSize(DesignConcept $concept): array
    {
        $pack = $concept->direction['pack'] ?? [];
        $width = (float) ($pack['label_width_mm'] ?? 0);
        $height = (float) ($pack['label_height_mm'] ?? 0);

        if ($width < 10 || $height < 10) {
            [$width, $height] = [80, 100];
        }

        return [(int) round($width * 10), (int) round($height * 10)];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function requireStrings(array $data, array $keys): array
    {
        $out = [];

        foreach ($keys as $key) {
            if (! is_string($data[$key] ?? null) || trim($data[$key]) === '') {
                throw new AiException("The AI response was missing {$key}. Please try again.");
            }

            $out[$key] = $data[$key];
        }

        return $out;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES);
    }
}
