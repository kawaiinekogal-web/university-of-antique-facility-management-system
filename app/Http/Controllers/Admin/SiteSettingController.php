<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use Illuminate\Http\Request;

class SiteSettingController extends Controller
{
    public function edit()
    {
        $title = SiteSetting::where('key', 'welcome_title')->value('value') ?: 'Kruhay Bambuhay!';
        $text = SiteSetting::where('key', 'welcome_text')->value('value')
            ?: 'Welcome to the University of Antique Facility Management System. The General Services Unit (GSU) is committed to providing top-tier logistical support, preventive maintenance, and administrative assistance across campus facilities.';

        return view('admin.settings.edit', compact('title', 'text'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'welcome_title' => ['required', 'string', 'max:120'],
            'welcome_text' => ['required', 'string', 'max:3000'],
        ]);

        foreach ($validated as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        return back()->with('status', 'Homepage welcome content updated.');
    }
}
