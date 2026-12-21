<?php

namespace Database\Seeders;

use App\Enums\CompanyType;
use App\Enums\UserRole;
use App\Models\BriefForm;
use App\Models\Company;
use App\Models\MediaAsset;
use App\Models\Project;
use App\Models\User;
use App\Services\ActionRouter;
use App\Services\DesignStudio;
use App\Services\ProjectCreator;
use App\Services\ProjectWorkflow;
use Illuminate\Database\Seeder;

/**
 * Local demo data: one user per role and a few projects at different stages.
 * Every account's password is "password".
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::query()->where('email', 'director@golocal.test')->exists()) {
            return;
        }

        // Generate demo concepts instantly with the placeholder AI, whatever the .env says.
        config(['ownlabel.ai.driver' => 'fake', 'queue.default' => 'sync', 'mail.default' => 'array']);

        $goLocal = Company::create(['name' => 'Go Local Wholesale', 'type' => CompanyType::GoLocal]);
        $distillery = Company::create(['name' => 'Highland Craft Distillers', 'type' => CompanyType::Supplier]);
        $household = Company::create(['name' => 'Northern Household Products', 'type' => CompanyType::Supplier]);
        $mngpCo = Company::create(['name' => 'MNGP', 'type' => CompanyType::Mngp]);

        $director = User::factory()->create(['name' => 'Dana Director', 'email' => 'director@golocal.test', 'role' => UserRole::Director, 'company_id' => $goLocal->id, 'job_title' => 'Buying Director']);
        User::factory()->create(['name' => 'Chris Cole', 'email' => 'chris@golocal.test', 'role' => UserRole::Director, 'company_id' => $goLocal->id, 'job_title' => 'Commercial Director']);
        $sam = User::factory()->create(['name' => 'Sam Supplier', 'email' => 'supplier@highland.test', 'role' => UserRole::Supplier, 'company_id' => $distillery->id, 'job_title' => 'Account Manager']);
        $priya = User::factory()->create(['name' => 'Priya Patel', 'email' => 'priya@northern.test', 'role' => UserRole::Supplier, 'company_id' => $household->id, 'job_title' => 'Packaging Technologist']);
        $morgan = User::factory()->create(['name' => 'Morgan Hughes', 'email' => 'mngp@mngp.test', 'role' => UserRole::Mngp, 'company_id' => $mngpCo->id, 'job_title' => 'QA & Labelling']);

        $creator = app(ProjectCreator::class);
        $workflow = app(ProjectWorkflow::class);
        $studio = app(DesignStudio::class);
        $router = app(ActionRouter::class);
        $form = BriefForm::defaultForm();
        $claims = MediaAsset::query()->pluck('id', 'name');

        $energy = $creator->create($director, $form, 'Tropical Energy Drink 500ml', [
            'product_category' => 'Energy drinks',
            'product_description' => 'A value energy drink to sit next to the big brands at a lower price. Tropical flavour, full sugar and a sugar-free variant later.',
            'brand_name' => 'Go Local Charge',
            'flavour_variant' => 'Tropical',
            'pack_format' => 'Can',
            'pack_size' => '500ml',
            'positioning' => 'Value',
            'target_shopper' => '18-35, convenience top-up shoppers, price aware.',
            'design_notes' => 'Bold and loud. Must look as good as the brand leaders from two metres away.',
            'claims' => [$claims['Vegan (placeholder)'], $claims['Widely recycled (placeholder)']],
            'target_rsp' => 1.29,
            'budget' => 18000,
            'target_cost' => 0.42,
        ], targetDate: now()->addMonths(3)->toDateString());

        $whisky = $creator->create($director, $form, 'Highland Blended Scotch Whisky 70cl', [
            'product_category' => 'Spirits',
            'product_description' => 'A smooth blended Scotch for the own-label spirits range, priced under the leading brands.',
            'brand_name' => 'Glen Local',
            'pack_format' => 'Glass bottle',
            'pack_size' => '70cl',
            'abv' => 40,
            'positioning' => 'Standard',
            'design_notes' => 'Heritage cues without looking old fashioned.',
            'claims' => [$claims['Widely recycled (placeholder)']],
            'target_rsp' => 17.99,
            'budget' => 25000,
            'target_cost' => 6.10,
        ], memberIds: [$sam->id], targetDate: now()->addMonths(5)->toDateString());

        $studio->approve($whisky->concepts()->first(), $director);
        $workflow->advance($whisky->fresh(), $director, 'Sam, over to you: can you produce this in your standard 70cl bottle?');
        $whisky->comments()->create(['user_id' => $sam->id, 'body' => 'Yes, our 70cl Kintyre bottle works. Samples in about three weeks, quote attached to follow.']);
        $router->contributed($whisky->fresh(), $sam, 'commented');

        $washingUp = $creator->create($director, $form, 'Lemon Washing-Up Liquid 500ml', [
            'product_category' => 'Household & cleaning',
            'product_description' => 'Everyday washing-up liquid with a fresh lemon scent.',
            'flavour_variant' => 'Lemon',
            'pack_format' => 'Plastic bottle',
            'pack_size' => '500ml',
            'positioning' => 'Value',
            'budget' => 9000,
        ], memberIds: [$priya->id, $morgan->id], targetDate: now()->addMonth()->toDateString());

        $studio->approve($washingUp->concepts()->first(), $director);

        foreach (range(1, 3) as $step) {
            $workflow->advance($washingUp->fresh(), $director);
        }

        $gin = $creator->create($director, $form, 'London Dry Gin 70cl', [
            'product_category' => 'Spirits',
            'product_description' => 'Classic London dry gin.',
            'pack_format' => 'Glass bottle',
            'pack_size' => '70cl',
            'abv' => 37.5,
            'positioning' => 'Standard',
        ], memberIds: [$sam->id, $morgan->id]);

        $studio->approve($gin->concepts()->first(), $director);

        while ($gin->fresh()->currentStage?->next() !== null) {
            $workflow->advance($gin->fresh(), $director);
        }

        Project::query()->update(['ai_status' => 'idle']);
    }
}
