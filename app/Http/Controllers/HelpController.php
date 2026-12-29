<?php

namespace App\Http\Controllers;

use App\Support\Help;
use Illuminate\Http\Request;

class HelpController extends Controller
{
    public function __invoke(Request $request)
    {
        $all = $request->boolean('all');

        return view('help', ['topics' => Help::topics($all ? null : $request->user()), 'all' => $all, 'more' => count(Help::topics(null)) > count(Help::topics($request->user()))]);
    }
}
