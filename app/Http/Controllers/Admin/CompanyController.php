<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CompanyType;
use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/companies', [
            'companies' => Company::query()->withCount('users')->orderBy('type')->orderBy('name')->get()
                ->map(fn (Company $company) => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'type' => $company->type->value,
                    'type_label' => $company->type->label(),
                    'contact_email' => $company->contact_email,
                    'users_count' => $company->users_count,
                ]),
            'types' => CompanyType::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = Company::create($this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$company->name} added."]);

        return back();
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $company->update($this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$company->name} updated."]);

        return back();
    }

    public function destroy(Company $company): RedirectResponse
    {
        if ($company->users()->exists()) {
            throw ValidationException::withMessages(['company' => 'Move or remove this company’s people first.']);
        }

        $company->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Company removed.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::enum(CompanyType::class)],
            'contact_email' => ['nullable', 'email', 'max:255'],
        ]);
    }
}
