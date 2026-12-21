<?php

namespace App\Services;

use App\Contracts\DesignAi;
use App\Enums\ConceptStatus;
use App\Models\DesignConcept;
use App\Services\Ai\AiException;
use App\Support\PackShot;
use App\Support\SvgArtwork;
use App\Support\ThrottledProgress;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Draws one planned concept: the AI writes the label, PackShot wraps it onto the
 * pack. Runs inside a parallel process, so it records every outcome on the concept
 * itself and never throws.
 */
class ConceptRenderer
{
    public function __construct(
        private DesignAi $ai,
        private SvgArtwork $svg,
        private PackShot $packShots,
    ) {}

    public function render(int $conceptId): void
    {
        $concept = DesignConcept::query()->find($conceptId);

        if ($concept === null || $concept->status !== ConceptStatus::Rendering) {
            return;
        }

        $progress = ThrottledProgress::make(
            fn (int $percent) => DesignConcept::query()->whereKey($conceptId)->toBase()->update(['progress' => $percent]),
        );

        try {
            $result = $this->ai->renderConcept($concept, $progress);

            $concept->update([
                'label_svg' => $this->svg->sanitize($result['label_svg']),
                'mockup_svg' => $this->svg->sanitize($this->packShots->forConcept($concept)),
                'direction' => [...($concept->direction ?? []), 'notes' => $result['notes']],
                'status' => ConceptStatus::Ready,
                'progress' => 100,
                'ai_model' => $result['model'],
                'error' => null,
            ]);
        } catch (Throwable $e) {
            $expected = $e instanceof AiException || $e instanceof InvalidArgumentException;

            if (! $expected) {
                Log::error('Design concept drawing failed', ['concept' => $conceptId, 'exception' => $e]);
            }

            $concept->update([
                'status' => ConceptStatus::Failed,
                'error' => $expected ? $e->getMessage() : 'Something went wrong drawing this concept. Please try again.',
            ]);
        }
    }
}
