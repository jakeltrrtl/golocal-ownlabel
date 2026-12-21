<?php

namespace App\Contracts;

use App\Models\DesignConcept;
use App\Models\Project;
use Closure;

/**
 * The creative engine behind the design studio. The Claude implementation
 * produces vector artwork (SVG); a fake implementation exists for demos and tests.
 * Product shots are drawn by App\Support\PackShot from the planned pack shape.
 *
 * Long-running methods take an optional progress callback, called with how far
 * the work has got as a fraction from 0 to 1.
 */
interface DesignAi
{
    /**
     * Read the brief and propose distinct creative directions, plus the pack format and its shape.
     *
     * @param  (Closure(float): void)|null  $progress
     * @return array{pack: array{format: string, description: string, label_width_mm: float|int, label_height_mm: float|int, material?: string, body_path?: string, closure_path?: string, body_box?: array<string, float|int>, label_box?: array<string, float|int>}, concepts: list<array{title: string, summary: string, palette: list<array{name: string, hex: string}>, typography: string, layout: string, imagery: string, pack_colour?: string, closure_colour?: string}>, model: string}
     */
    public function planConcepts(Project $project, ?Closure $progress = null): array;

    /**
     * Draw one direction as flat front-of-pack label artwork.
     *
     * @param  (Closure(float): void)|null  $progress
     * @return array{label_svg: string, notes: string, model: string}
     */
    public function renderConcept(DesignConcept $concept, ?Closure $progress = null): array;

    /**
     * Respond to a chat message about a concept, optionally returning a revised design.
     *
     * @param  list<array{role: string, content: string}>  $history
     * @return array{reply: string, revised: bool, title: string, summary: string, label_svg: string, model: string}
     */
    public function reviseConcept(DesignConcept $concept, string $message, array $history): array;

    /**
     * Draft a cutter guide (dieline) and print specification for an approved concept.
     *
     * @return array{cutter_guide_svg: string, print_spec: array<string, mixed>, model: string}
     */
    public function productionPack(DesignConcept $concept): array;
}
