<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One question (role "user") or one answer (role "answer") with the figures it rests on. */
class ChatMessage extends Model
{
    protected $fillable = ['chat_id', 'role', 'text', 'data'];

    protected $casts = ['data' => 'array'];

    /** The answer as safe HTML: paragraphs, lists and bold only. Links and pictures written by a model are never followed. */
    public function html(): string
    {
        $out = '';
        $list = false;
        foreach (preg_split('/\R/u', trim($this->text)) as $line) {
            $line = trim(preg_replace('/^#{1,6}\s+/', '', $line));
            $item = (bool) preg_match('/^(?:[-*•]|\d{1,2}[.)])\s+(.*)$/u', $line, $m);
            $s = preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', e($item ? $m[1] : $line));
            if ($item !== $list) {
                $out .= $item ? '<ul>' : '</ul>';
                $list = $item;
            }
            $out .= $item ? "<li>$s</li>" : ($s === '' ? '' : "<p>$s</p>");
        }

        return $out.($list ? '</ul>' : '');
    }
}
