<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\Chat\Model;
use App\Services\Chat\Python;
use App\Services\Vouchers;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    private const KEYS = ['organisation_en', 'organisation_hi', 'address', 'backup_path', 'prepared_by', 'ai_mode', 'ai_url', 'ai_model'];

    private const VR = ['vr_in', 'vr_out', 'vr_count'];

    public function edit()
    {
        return view('users.settings', ['approval' => Setting::approval(), 's' => collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => Setting::get($k)]), 'vr' => array_combine(self::VR, array_map(fn ($k) => Vouchers::letters($k), ['in', 'out', 'count'])), 'next' => Setting::get('next_gate_pass', '1'), 'logo' => (bool) Setting::get('logo'), 'ai' => $ai = new Model, 'state' => $ai->status(), 'python' => Python::status()]);
    }

    public function update(Request $request)
    {
        $request->merge(array_map(fn ($v) => strtoupper(trim((string) $v)), $request->only(self::VR)));
        $letters = ['sometimes', 'required', 'regex:/^[A-Z]{1,4}$/'];
        $data = $request->validate(['approval' => 'sometimes|boolean', 'vr_in' => [...$letters, 'different:vr_out', 'different:vr_count'], 'vr_out' => [...$letters, 'different:vr_count'], 'vr_count' => $letters, 'organisation_en' => 'required|string|max:200', 'organisation_hi' => 'nullable|string|max:200', 'address' => 'nullable|string|max:300', 'backup_path' => 'nullable|string|max:250', 'prepared_by' => 'nullable|string|max:120',
            'ai_mode' => 'sometimes|in:off,local,online', 'ai_url' => 'nullable|url|starts_with:http://,https://|max:250', 'ai_model' => 'nullable|string|max:120|regex:/^[\w.:\/\-]+$/',
            'next_gate_pass' => 'required|integer|max:99999999|min:'.((int) \App\Models\Issue::max('gate_pass_no') + 1), 'logo' => 'nullable|image|mimes:png,jpg,jpeg|max:2048'],
            ['ai_model.regex' => __('Write the name of the model exactly, for example :name.', ['name' => Model::LOCAL_MODEL]), 'regex' => __('Use 1 to 4 English letters.'), 'different' => __('Each kind of entry needs its own letters.')]);
        if (! empty($data['backup_path']) && (! is_dir($data['backup_path']) || ! is_writable($data['backup_path']))) {
            return back()->withInput()->with('error', __('The backup folder does not exist or cannot be written: :folder', ['folder' => $data['backup_path']]));
        }
        if ($request->file('logo')) {
            $data['logo'] = $request->file('logo')->store('logo', 'local');
        } else {
            unset($data['logo']);
        }
        // An address or model name of the other kind of AI does not fit any more.
        if (isset($data['ai_mode'])) {
            $data['ai_mode'] === 'online' || $data['ai_url'] = null;
            if ($data['ai_mode'] !== Setting::get('ai_mode', 'local') && ($data['ai_model'] ?? null) === Setting::get('ai_model')) {
                $data['ai_model'] = null;
            }
        }
        foreach ($data as $k => $v) {
            Setting::put($k, $v === null ? null : (string) $v);
        }
        Model::forget();
        ActivityLog::record('settings changed', null, ['new' => $data]);

        return back()->with('done', __('Saved.'));
    }
}
