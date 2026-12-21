<?php

namespace App\Jobs;

use App\Contracts\DesignAi;
use App\Models\ProductionDocument;
use App\Services\Ai\AiException;
use App\Support\SvgArtwork;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Drafts a cutter guide and print spec for the approved concept.
 */
class GenerateProductionPack implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Seconds before the worker kills the job; set from DESIGN_AI_TIMEOUT. */
    public int $timeout = 960;

    public function __construct(public ProductionDocument $document)
    {
        $this->timeout = (int) config('ownlabel.ai.timeout', 900) + 60;
    }

    public function handle(DesignAi $ai, SvgArtwork $svg): void
    {
        $document = $this->document;

        if ($document->concept === null) {
            $this->failed(new AiException('The approved design no longer exists.'));

            return;
        }

        try {
            $result = $ai->productionPack($document->concept);

            $document->update([
                'cutter_guide_svg' => $svg->sanitize($result['cutter_guide_svg']),
                'print_spec' => $result['print_spec'],
                'status' => 'ready',
                'ai_model' => $result['model'],
                'error' => null,
            ]);

            $document->project->log('production_pack_ready', 'drafted the cutter guide and print spec');
        } catch (Throwable $e) {
            $this->failed($e);
        }
    }

    public function failed(Throwable $e): void
    {
        if (! $e instanceof AiException && ! $e instanceof InvalidArgumentException) {
            Log::error('Production pack failed', ['document' => $this->document->id, 'exception' => $e]);
        }

        $this->document->update([
            'status' => 'failed',
            'error' => $e instanceof AiException || $e instanceof InvalidArgumentException
                ? $e->getMessage()
                : 'Something went wrong drafting the production pack. Please try again.',
        ]);
    }
}
