<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CompanyRequest;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CompanyAdminController extends Controller
{
    public function index(): View
    {
        $companies = Company::withCount('jobPosts')->orderBy('name')->paginate(20);

        return view('admin.companies.index', compact('companies'));
    }

    public function create(): View
    {
        return view('admin.companies.form', ['company' => new Company]);
    }

    public function store(CompanyRequest $request): RedirectResponse
    {
        $company = Company::create($request->validated());

        return redirect()->route('admin.companies.index')->with('success', "Company \"{$company->name}\" created.");
    }

    public function edit(Company $company): View
    {
        return view('admin.companies.form', compact('company'));
    }

    public function update(CompanyRequest $request, Company $company): RedirectResponse
    {
        $company->update($request->validated());

        return redirect()->route('admin.companies.index')->with('success', "Company \"{$company->name}\" updated.");
    }

    public function destroy(Company $company): RedirectResponse
    {
        if ($company->jobPosts()->exists()) {
            return back()->with('error', 'Delete or move this company\'s jobs first.');
        }
        $company->delete();

        return redirect()->route('admin.companies.index')->with('success', "Company \"{$company->name}\" deleted.");
    }
}
