<?php

namespace Database\Seeders;

use App\Enums\FieldType;
use App\Enums\MediaCategory;
use App\Enums\MediaStatus;
use App\Enums\StageKind;
use App\Enums\UserRole;
use App\Models\BriefForm;
use App\Models\Journey;
use App\Models\MediaAsset;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * The defaults a fresh install needs: a starter brief form, a starter journey
 * and placeholder claim icons. Directors can edit all of these in the app.
 */
class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        $this->briefForm();
        $this->journey();
        $this->placeholderIcons();
    }

    private function briefForm(): void
    {
        if (BriefForm::query()->exists()) {
            return;
        }

        $form = BriefForm::create([
            'name' => 'New own-label product brief',
            'description' => 'Tell us about the product you want to create. The AI uses everything here (except director-only fields) to propose designs.',
            'is_default' => true,
            'is_active' => true,
        ]);

        $fields = [
            ['product_category', 'Product category', FieldType::Select, true, false, ['Spirits', 'Beer & cider', 'Soft drinks', 'Energy drinks', 'Household & cleaning', 'Food & grocery', 'Health & beauty', 'Other']],
            ['product_description', 'Describe the product idea', FieldType::Textarea, true, false, null, 'What is it, who is it for and why will it sell?'],
            ['brand_name', 'Brand or range name', FieldType::Text, false, false, null, 'Leave blank if you want the AI to suggest one.'],
            ['flavour_variant', 'Flavour or variant', FieldType::Text, false, false, null, 'For example "Tropical", "Original", "Lemon fresh".'],
            ['pack_format', 'Pack format', FieldType::Select, true, false, ['Glass bottle', 'Plastic bottle', 'Can', 'Jar', 'Carton or box', 'Pouch', 'Tube', 'Other']],
            ['pack_size', 'Pack size', FieldType::Text, true, false, null, 'For example 70cl, 330ml, 500ml, 1kg.'],
            ['abv', 'ABV % (alcoholic drinks only)', FieldType::Number, false, false],
            ['positioning', 'Price positioning', FieldType::Select, true, false, ['Value', 'Standard', 'Premium']],
            ['target_shopper', 'Target shopper', FieldType::Textarea, false, false],
            ['design_notes', 'Look and feel', FieldType::Textarea, false, false, null, 'Colours, mood, must-haves and anything to avoid.'],
            ['example_products', 'Example products and references', FieldType::Files, false, false, null, 'Photos or PDFs of products you like, competitors, mood boards.'],
            ['claims', 'Claims and certifications', FieldType::Claims, false, false, null, 'Tick the claims this product carries. The approved logos are added to the design.'],
            ['target_rsp', 'Target retail price (RSP)', FieldType::Currency, false, false],
            ['budget', 'Project budget', FieldType::Currency, false, true, null, 'Only directors can see this.'],
            ['target_cost', 'Target cost price per unit', FieldType::Currency, false, true, null, 'Only directors can see this.'],
            ['internal_notes', 'Internal notes', FieldType::Textarea, false, true, null, 'Only directors can see this.'],
        ];

        foreach ($fields as $position => $field) {
            $form->fields()->create([
                'key' => $field[0],
                'label' => $field[1],
                'type' => $field[2],
                'required' => $field[3],
                'director_only' => $field[4],
                'options' => $field[5] ?? null,
                'help_text' => $field[6] ?? null,
                'position' => $position,
            ]);
        }
    }

    private function journey(): void
    {
        if (Journey::query()->exists()) {
            return;
        }

        $journey = Journey::create([
            'name' => 'Own-label product development',
            'description' => 'From brief to launch: AI concepts, supplier, quality control, production artwork and sign-off.',
            'is_default' => true,
        ]);

        $stages = [
            ['AI concept design', 'The AI proposes designs from the brief. Chat with it to refine them, then approve one.', StageKind::AiDesign, UserRole::Director, true, 5, 'violet'],
            ['Supplier introduction', 'Introduce the approved concept to a supplier. They confirm they can produce it and share costs and lead times.', StageKind::Standard, UserRole::Supplier, true, 5, 'sky'],
            ['Supplier artwork & samples', 'The supplier uploads production artwork and sends samples for review.', StageKind::Standard, UserRole::Supplier, true, 10, 'amber'],
            ['MNGP quality & back of pack', 'MNGP checks quality, compliance and supplies the back-of-pack copy.', StageKind::Standard, UserRole::Mngp, true, 7, 'emerald'],
            ['Production artwork', 'Final print-ready files: the AI can draft the cutter guide and print spec for the printer to confirm.', StageKind::Production, UserRole::Director, true, 5, 'rose'],
            ['Final sign-off', 'Directors check everything and approve the launch.', StageKind::Standard, UserRole::Director, true, 3, 'slate'],
            ['Launched', 'The product is live.', StageKind::Complete, UserRole::Director, true, null, 'green'],
        ];

        foreach ($stages as $position => $stage) {
            $journey->stages()->create([
                'name' => $stage[0],
                'description' => $stage[1],
                'kind' => $stage[2],
                'responsible_role' => $stage[3],
                'requires_approval' => $stage[4],
                'target_days' => $stage[5],
                'color' => $stage[6],
                'position' => $position,
            ]);
        }
    }

    /**
     * Simple labelled placeholders so the claims picker works out of the box.
     * Replace them with the official artwork for each mark before real use.
     */
    private function placeholderIcons(): void
    {
        if (MediaAsset::query()->exists()) {
            return;
        }

        $icons = [
            ['Vegan (placeholder)', MediaCategory::Dietary, 'VEGAN', '#2E7D32'],
            ['Vegetarian (placeholder)', MediaCategory::Dietary, 'VEGETARIAN', '#558B2F'],
            ['Halal (placeholder)', MediaCategory::Certification, 'HALAL', '#00695C'],
            ['Gluten free (placeholder)', MediaCategory::Allergen, 'GLUTEN FREE', '#EF6C00'],
            ['Widely recycled (placeholder)', MediaCategory::Recycling, 'RECYCLE', '#1565C0'],
            ['Go Local logo (placeholder)', MediaCategory::Logo, 'GO LOCAL', '#C62828'],
        ];

        foreach ($icons as [$name, $category, $text, $colour]) {
            $size = strlen($text) > 8 ? 13 : 17;
            $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><circle cx="60" cy="60" r="56" fill="#fff" stroke="{$colour}" stroke-width="6"/><circle cx="60" cy="60" r="44" fill="{$colour}"/><text x="60" y="66" font-family="Arial, sans-serif" font-weight="700" font-size="{$size}" fill="#fff" text-anchor="middle">{$text}</text></svg>
SVG;
            $path = 'media/placeholder-'.strtolower(str_replace(' ', '-', $text)).'.svg';
            Storage::disk('local')->put($path, $svg);

            MediaAsset::create([
                'name' => $name,
                'category' => $category,
                'description' => 'Placeholder: replace with the official artwork.',
                'disk' => 'local',
                'path' => $path,
                'mime_type' => 'image/svg+xml',
                'size' => strlen($svg),
                'status' => MediaStatus::Approved,
                'reviewed_at' => now(),
            ]);
        }
    }
}
