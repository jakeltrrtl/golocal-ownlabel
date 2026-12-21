<?php

namespace App\Contracts;

use App\Models\DesignConcept;
use App\Models\Project;

/**
 * The creative engine behind the design studio. The Claude implementation
 * produces vector artwork (SVG); a fake implementation exists for demos and tests.
 */
interface DesignAi
{
    /**
     * Read the brief and propose distinct creative directions plus the pack format.
     *
     * @return array{pack: array{format: string, description: string, label_width_mm: float|int, label_height_mm: float|int}, concepts: list<array{title: string, summary: string, palette: list<array{name: string, hex: string}>, typography: string, layout: string, imagery: string}>, model: string}
     */
    public function planConcepts(Project $project): array;

    /**
     * Draw one direction as flat label artwork and as a product mockup.
     *
     * @return array{label_svg: string, mockup_svg: string, notes: string, model: string}
     */
    public function renderConcept(DesignConcept $concept): array;

    /**
     * Respond to a chat message about a concept, optionally returning a revised design.
     *
     * @param  list<array{role: string, content: string}>  $history
     * @return array{reply: string, revised: bool, title: string, summary: string, label_svg: string, mockup_svg: string, model: string}
     */
    public function reviseConcept(DesignConcept $concept, string $message, array $history): array;

    /**
     * Draft a cutter guide (dieline) and print specification for an approved concept.
     *
     * @return array{cutter_guide_svg: string, print_spec: array<string, mixed>, model: string}
     */
    public function productionPack(DesignConcept $concept): array;
}
