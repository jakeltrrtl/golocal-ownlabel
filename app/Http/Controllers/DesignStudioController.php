<?php

namespace App\Http\Controllers;

use App\Models\DesignConcept;
use App\Models\ProductionDocument;
use App\Models\Project;
use App\Services\DesignStudio;
use App\Support\SvgArtwork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * The AI design studio: generate concepts, chat to revise them, approve one,
 * and draft the production pack (cutter guide + print spec).
 */
class DesignStudioController extends Controller
{
    public function __construct(private DesignStudio $studio) {}

    public function generate(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('design', $project);

        $this->studio->generate($project, $request->user());

        Inertia::flash('toast', ['type' => 'info', 'message' => 'The AI is drafting new concepts. You can follow its progress on this page.']);

        return back();
    }

    public function chat(Request $request, Project $project, DesignConcept $concept): RedirectResponse
    {
        Gate::authorize('design', $project);

        $data = $request->validate(['message' => ['required', 'string', 'max:4000']]);
        $this->studio->chat($concept, $request->user(), trim($data['message']));

        return back();
    }

    public function approve(Request $request, Project $project, DesignConcept $concept): RedirectResponse
    {
        Gate::authorize('approveDesign', $project);

        $this->studio->approve($concept, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "\"{$concept->title}\" approved. You can now move the project on."]);

        return back();
    }

    public function production(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('production', $project);

        $this->studio->productionPack($project, $request->user());

        Inertia::flash('toast', ['type' => 'info', 'message' => 'The AI is drafting the cutter guide and print spec.']);

        return back();
    }

    public function label(Request $request, DesignConcept $concept, SvgArtwork $artwork): Response
    {
        Gate::authorize('view', $concept->project);
        abort_if($concept->label_svg === null, 404);

        return $this->svg($artwork->renderLabel($concept), $this->filename($concept, 'label'), $request->boolean('download'));
    }

    public function mockup(Request $request, DesignConcept $concept, SvgArtwork $artwork): Response
    {
        Gate::authorize('view', $concept->project);
        abort_if($concept->mockup_svg === null, 404);

        return $this->svg($artwork->renderMockup($concept), $this->filename($concept, 'mockup'), $request->boolean('download'));
    }

    public function cutterGuide(Request $request, ProductionDocument $document): Response
    {
        Gate::authorize('view', $document->project);
        abort_if($document->cutter_guide_svg === null, 404);

        $name = Str::slug($document->project->reference.' '.$document->project->name).'-cutter-guide-draft.svg';

        return $this->svg($document->cutter_guide_svg, $name, $request->boolean('download'));
    }

    private function filename(DesignConcept $concept, string $kind): string
    {
        return Str::slug($concept->project->reference.' '.$concept->title.' v'.$concept->version).'-'.$kind.'.svg';
    }

    /**
     * Generated SVG is sanitised when stored; it is also served with a CSP that
     * blocks scripts and any outside requests, as a second line of defence.
     */
    private function svg(string $svg, string $filename, bool $download): Response
    {
        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$filename.'"',
        ]);
    }
}
