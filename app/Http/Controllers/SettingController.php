<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    private const KEYS = ['organisation_en', 'organisation_hi', 'address', 'backup_path'];

    public function edit()
    {
        return view('users.settings', ['s' => collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => Setting::get($k)]), 'next' => Setting::get('next_gate_pass', '1'), 'logo' => (bool) Setting::get('logo')]);
    }

    public function update(Request $request)
    {
        $data = $request->validate(['organisation_en' => 'required|string|max:200', 'organisation_hi' => 'nullable|string|max:200', 'address' => 'nullable|string|max:300', 'backup_path' => 'nullable|string|max:250',
            'next_gate_pass' => 'required|integer|max:99999999|min:'.((int) \App\Models\Issue::max('gate_pass_no') + 1), 'logo' => 'nullable|image|mimes:png,jpg,jpeg|max:2048']);
        if (! empty($data['backup_path']) && (! is_dir($data['backup_path']) || ! is_writable($data['backup_path']))) {
            return back()->withInput()->with('error', __('The backup folder does not exist or cannot be written: :folder', ['folder' => $data['backup_path']]));
        }
        if ($request->file('logo')) {
            $data['logo'] = $request->file('logo')->store('logo', 'local');
        } else {
            unset($data['logo']);
        }
        foreach ($data as $k => $v) {
            Setting::put($k, $v === null ? null : (string) $v);
        }
        ActivityLog::record('settings changed', null, ['new' => $data]);

        return back()->with('done', __('Saved.'));
    }
}
