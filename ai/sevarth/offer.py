"""Questions to press. When a question was not understood, the nearest ones that do have an answer are offered."""
import functools
import math
import os
import re

from .words import alike, canon, fold, tokens

FILE = os.path.join(os.path.dirname(__file__), "..", "ask.txt")
SMALL = set("a an the is are was were be do does did i you we us me my our your it its this that of in on at to for from by with and or as can could will would should shall may please tell show give get want know about what which who how when where why many much any some there here have has had not no yes im am ok so if then "
            "ka ki ke ko se me mein hai hain he kya kaun kaise kab kaha kahan ho hota hoti karo kare batao bataiye mujhe hum ek aur bhi का की के को से में है हैं क्या कौन कैसे कब कहां हो करो बताओ मुझे हम एक और भी".split())


@functools.lru_cache(1)
def load() -> list:
    out = []
    with open(FILE, encoding="utf-8") as f:
        for line in f:
            line = line.strip()
            if "|" not in line or line.startswith("#"):
                continue
            q, _, more = line.partition(" # ")
            first = q.startswith("*")
            en, hi = [x.strip() for x in q.lstrip("* ").split("|")]
            out.append({"en": en, "hi": hi, "first": first, "words": _weigh(re.sub(r"\{\w+\}", " ", f"{en} {hi} {more}")), "slot": re.findall(r"\{(\w+)\}", en)})
    return out


def _weigh(text: str) -> set:
    """The words that count, as they are and in the plain words of words.py."""
    raw = tokens(text)
    return {w.rstrip("s") if w.isascii() and len(w) > 3 else w for w in {*raw, *(x for x in canon(raw)[0] if isinstance(x, str))} if w and w not in SMALL and (len(w) > 1 or not w.isascii())}


def near(me, p, most: int = 4) -> tuple:
    """(questions, did any come near?)"""
    bank = load()
    have = _weigh(p.text or "")
    seen = lambda w: sum(w in b["words"] for b in bank)
    # A name with a typing mistake: "babna" for "Babina"
    fill = {k: v[0] for k, v in p.where.items() if k in ("item", "place") and v}
    sure = bool(fill)
    for w in p.unknown:
        if len(w) > 3 and not any(alike(fold(w), x) >= 80 for b in bank for x in b["words"]):
            for en in me.mind.names.near(w, 1):
                kind = next((k for k in ("item", "place") if en in me.mind.names.kinds.get(k, [])), None)
                if kind and kind not in fill and alike(fold(w), fold(en)) >= 72:
                    fill[kind], sure = en, True
    got = []
    for n, b in enumerate(bank):
        s = 0
        for w in have:
            m = 1 if w in b["words"] else max((alike(w, x) / 100 for x in b["words"] if len(w) > 3 and len(x) > 3 and x[0] == w[0]), default=0)
            if m >= .8:
                s += m * math.log(1 + len(bank) / (1 + seen(w)))
        s += 2.2 * sum(k in fill for k in b["slot"]) if sure else 0
        got.append((s, -n, b))
    got.sort(key=lambda r: r[:2], reverse=True)
    close = got[0][0] >= 1.2
    top = [b for s, _, b in got if s >= max(1.2, .45 * got[0][0])] if close else []
    return [_fill(me, b, fill) for b in top + [b for b in bank if b["first"] and b not in top]][:most + 4], close


def _fill(me, b, fill) -> str:
    q = b["hi" if me.hi else "en"]
    for k in b["slot"]:
        n = fill.get(k) or me.d.one(f"SELECT {k} FROM sent WHERE {k} <> 'Not recorded' GROUP BY {k} ORDER BY COUNT(*) DESC LIMIT 1") or next(iter(me.mind.names.kinds.get(k, [])), None)
        if not n:
            return ""
        q = q.replace("{" + k + "}", me.name(k, n))
    return q


def works(me, q: str) -> bool:
    """Has this user an answer to the question? Tried out, so that no button leads nowhere."""
    from .answer import Answer
    try:
        plan = me.mind.read(q)
        if plan.kind == "unknown" or plan.unknown and plan.kind not in ("guide", "bot"):
            return False
        a = Answer(me.d, me.mind, me.lang)
        a.quiet = True
        out = a.run(plan)
        return out["kind"] != "unknown" and not out.get("denied") and bool(out.get("text"))
    except Exception:
        return False


def give(me, questions=None, most: int = 4):
    """Puts the questions under the answer. Without any: the usual first ones."""
    if getattr(me, "quiet", False):
        return
    asked = fold(getattr(me, "asked", "") or "").strip(" ?।")
    out = []
    for q in questions if questions is not None else [_fill(me, b, {}) for b in load() if b["first"]]:
        if q and q not in out and fold(q).strip(" ?।") != asked and works(me, q):
            out.append(q)
        if len(out) >= most:
            break
    me.out["next"] = out
