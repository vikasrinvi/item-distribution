"""Periods in a question. "This year" is the financial year, as everywhere in the register."""
import calendar
import re
from datetime import date, timedelta

from .words import fold

MONTHS = {}
for i, ways in enumerate(["january jan janvari janwari जनवरी", "february feb farvari farwari फरवरी", "march mar maarch मार्च", "april apr aprail अप्रैल", "may mai मई", "june jun जून", "july jul julai जुलाई",
                          "august aug agast अगस्त", "september sep sept sitambar सितंबर सितम्बर", "october oct aktubar अक्टूबर अक्तूबर", "november nov navambar नवंबर नवम्बर", "december dec disambar दिसंबर दिसम्बर"], 1):
    for w in ways.split():
        MONTHS[fold(w)] = i
SEASONS = {"winter": (11, 2), "winters": (11, 2), "sardi": (11, 2), "sardiyon": (11, 2), "thand": (11, 2), "सर्दी": (11, 2), "सर्दियों": (11, 2), "ठंड": (11, 2), "summer": (4, 6), "garmi": (4, 6), "garmiyon": (4, 6), "गर्मी": (4, 6), "गर्मियों": (4, 6)}
YEAR = "year years saal sal varsh साल वर्ष fy".split()
MONTH = "month months mahina mahine maheene maah महीना महीने महीनों माह".split()
WEEK = "week weeks hafta hafte हफ्ते हफ्ता सप्ताह".split()
DAY = "day days din dino दिन दिनों".split()
LAST = "last previous past pichla pichle pichli pichhle pichhla gat पिछला पिछले पिछली गत prior".split()
THIS = "this current is iss chalu इस चालू वर्तमान".split()
NEXT = "next coming upcoming following agla agle agli aanewale aanewala aanewali aagami अगला अगले अगली आगामी".split()
BEFORE = "before until till upto up tak तक".split()
AFTER = "since after onwards baad बाद".split()
NUM = {"one": 1, "two": 2, "three": 3, "four": 4, "five": 5, "six": 6, "seven": 7, "eight": 8, "nine": 9, "ten": 10, "twelve": 12, "do": 2, "teen": 3, "char": 4, "paanch": 5, "panch": 5, "che": 6, "chhah": 6, "das": 10, "एक": 1, "दो": 2, "तीन": 3, "चार": 4, "पांच": 5, "छह": 6, "छः": 6, "दस": 10}


def fy_of(d: date) -> int:
    return d.year if d.month >= 4 else d.year - 1


def fy_name(y: int) -> str:
    return f"{y}-{(y + 1) % 100:02d}"


def fy(y: int) -> dict:
    return {"from": f"{y}-04-01", "to": f"{y + 1}-03-31", "label": fy_name(y), "size": "year"}


def month(y: int, m: int) -> dict:
    return {"from": f"{y}-{m:02d}-01", "to": f"{y}-{m:02d}-{calendar.monthrange(y, m)[1]}", "label": f"{y}-{m:02d}", "size": "month"}


def span(a: date, b: date, size: str = "span") -> dict:
    return {"from": a.isoformat(), "to": b.isoformat(), "label": None, "size": size}


def back(d: date, months: int) -> date:
    n = d.year * 12 + d.month - 1 - months
    return date(n // 12, n % 12 + 1, 1)


def day(s: str):
    m = re.fullmatch(r"(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})", s)
    p = (m[1], m[2], m[3]) if m else None
    if not p and (m := re.fullmatch(r"(\d{1,2})[-/.](\d{1,2})[-/.](\d{2}|\d{4})", s)):
        p = (m[3] if len(m[3]) == 4 else "20" + m[3], m[2], m[1])
    try:
        return date(*map(int, p)) if p else None
    except ValueError:
        return None


def find(toks: list, today: str):
    """(tokens with the periods as {"time": ...}, list of periods)"""
    now = date.fromisoformat(today)
    out, i = [], 0

    def tok(k):
        return toks[k] if 0 <= k < len(toks) and isinstance(toks[k], str) else ""

    def year_at(k):
        """A year word at k: (kind, year, how many tokens)."""
        t = tok(k)
        if m := re.fullmatch(r"(?:20)?(\d\d)\s?-\s?(?:20)?(\d\d)", t):
            if (int(m[1]) + 1) % 100 == int(m[2]):
                return "fy", 2000 + int(m[1]), 1
        if re.fullmatch(r"20[0-4]\d", t):
            return "cal", int(t), 1
        return None

    def put(p, n):
        nonlocal i
        out.append({"time": p})
        i += n

    while i < len(toks):
        t = tok(i)
        if not t:
            out.append(toks[i])
            i += 1
            continue
        if (d := day(t)):
            put(span(d, d, "day"), 1)
            continue
        if t in ("fy", "financial") and (y := year_at(i + (2 if tok(i + 1) in YEAR else 1))):
            put(fy(y[1]), (2 if tok(i + 1) in YEAR else 1) + 1)
            continue
        if (y := year_at(i)):
            if y[0] == "fy":
                put(fy(y[1]), 1 + (tok(i + 1) in YEAR))
            else:
                put({"from": f"{y[1]}-01-01", "to": f"{y[1]}-12-31", "label": str(y[1]), "size": "year"}, 1 + (tok(i + 1) in YEAR))
            continue
        # 5 december 2025, december 5, december 2025, december
        m = MONTHS.get(t)
        if m and not (t == "may" and not (year_at(i + 1) or tok(i - 1) in ("in", "since", "from", "of", "between", "and", "to", "till", "until", "last", "this", "by"))):
            y, n = None, 1
            before = out[-1] if out and isinstance(out[-1], str) and re.fullmatch(r"\d{1,2}(?:st|nd|rd|th)?", out[-1]) and 1 <= int(re.match(r"\d+", out[-1])[0]) <= 31 else None
            if before:
                out.pop()
            elif re.fullmatch(r"\d{1,2}(?:st|nd|rd|th)?", tok(i + 1)) and 1 <= int(re.match(r"\d+", tok(i + 1))[0]) <= 31:
                before, n = re.match(r"\d+", tok(i + 1))[0], 2
            if not before and tok(i + n) in ("across", "in", "of", "during") and (q := year_at(i + n + 1)) and q[0] == "cal":
                n += 1
            if (q := year_at(i + n)) and q[0] == "cal":
                y, n = q[1], n + 1
            elif q:
                y, n = (q[1] if m >= 4 else q[1] + 1), n + 1
            elif tok(i - 1) in LAST and m >= now.month:
                y = now.year - 1
            y = y or (now.year if m <= now.month else now.year - 1)
            if out and out[-1] in LAST + THIS:
                out.pop()
            if before:
                before = re.match(r"\d+", before)[0]
                try:
                    d = date(y, m, int(before))
                    put(span(d, d, "day"), n)
                    continue
                except ValueError:
                    pass
            put(month(y, m), n)
            continue
        if t in SEASONS:
            a, b = SEASONS[t]
            back_one = tok(i - 1) in LAST
            y = now.year if now.month >= a else now.year - 1
            y -= back_one and (now.month >= a or a > b and now.month <= b)
            if out and out[-1] in LAST + THIS:
                out.pop()
            n = 1
            if (q := year_at(i + 1)):
                y, n = q[1] + (q[0] == "fy" and a < 4), 2
            elif tok(i + 1) in LAST + THIS and tok(i + 2) in YEAR:
                y, n = fy_of(now) - (tok(i + 1) in LAST), 3
            e = y + (b < a)
            put({"from": f"{y}-{a:02d}-01", "to": f"{e}-{b:02d}-{calendar.monthrange(e, b)[1]}", "label": None, "size": "span", "season": (a, b)}, n)
            continue
        if t in ("today", "aaj", "आज"):
            put(span(now, now, "day"), 1)
            continue
        if t in ("tomorrow",):
            put(span(now + timedelta(1), now + timedelta(1), "day"), 1)
            continue
        if t in ("yesterday", "kal", "कल"):
            put(span(now - timedelta(1), now - timedelta(1), "day"), 1)
            continue
        # 2 years ago, do saal pehle
        ago = int(t) if re.fullmatch(r"\d{1,2}", t) else NUM.get(t)
        if ago and tok(i + 2) in ("ago", "back", "pehle", "pahle", "पहले") and tok(i + 1) in YEAR + MONTH + WEEK + DAY:
            u = tok(i + 1)
            if u in YEAR:
                put(fy(fy_of(now) - ago), 3)
            elif u in MONTH:
                d = back(now, ago)
                put(month(d.year, d.month), 3)
            else:
                d = now - timedelta(ago * (7 if u in WEEK else 1))
                put(span(d - timedelta(d.weekday()), d - timedelta(d.weekday()) + timedelta(6)) if u in WEEK else span(d, d, "day"), 3)
            continue
        # last 6 months, pichle 3 saal, last year, this month
        if t in LAST + THIS:
            k = i + 1
            n = int(tok(k)) if re.fullmatch(r"\d{1,3}", tok(k)) else NUM.get(tok(k))
            if n:
                k += 1
            unit = tok(k)
            if unit in ("financial", "वित्तीय") and tok(k + 1) in YEAR:
                k, unit = k + 1, tok(k + 1)
            is_last = t in LAST
            if n and is_last and unit in YEAR + MONTH + WEEK + DAY:
                if unit in YEAR:
                    p = span(date(fy_of(now) - n + 1, 4, 1), now)
                elif unit in MONTH:
                    p = span(back(now, n - 1), now)
                else:
                    p = span(now - timedelta(n * (7 if unit in WEEK else 1) - 1), now)
                put(p, k - i + 1)
                continue
            if not n and unit in YEAR:
                put(fy(fy_of(now) - is_last), k - i + 1)
                continue
            if not n and unit in MONTH:
                d = back(now, int(is_last))
                put(month(d.year, d.month), k - i + 1)
                continue
            if not n and unit in WEEK:
                a = now - timedelta(now.weekday() + 7 * is_last)
                put(span(a, a + timedelta(6)), k - i + 1)
                continue
            if not n and unit in ("quarter", "timahi", "तिमाही"):
                a = back(date(now.year, (now.month - 1) // 3 * 3 + 1, 1), 3 * is_last)
                b = back(a, -3) - timedelta(1)
                put(span(a, b), k - i + 1)
                continue
        # next month, coming 3 months, agle saal, aane wale mahine
        two = t in ("aane", "ane", "आने") and tok(i + 1) in ("wale", "wala", "wali", "vale", "वाले", "वाला", "वाली")
        if t in NEXT or two:
            k = i + 1 + two
            n = int(tok(k)) if re.fullmatch(r"\d{1,2}", tok(k)) else 3 if tok(k) in ("few", "kuch", "kuchh", "कुछ") else NUM.get(tok(k))
            if n:
                k += 1
            unit = tok(k)
            if unit in ("financial", "वित्तीय") and tok(k + 1) in YEAR:
                k, unit = k + 1, tok(k + 1)
            if not n and unit in ("months", "महीनों", "mahino", "mahinon"):
                n = 3
            p = None
            if unit in YEAR:
                p = fy(fy_of(now) + 1) if (n or 1) == 1 else span(date(fy_of(now) + 1, 4, 1), date(fy_of(now) + 1 + n, 3, 31))
            elif unit in MONTH:
                a = back(now, -1)
                p = month(a.year, a.month) if (n or 1) == 1 else span(a, back(a, -n) - timedelta(1))
            elif unit in WEEK:
                a = now + timedelta(7 - now.weekday())
                p = span(a, a + timedelta(7 * (n or 1) - 1))
            elif unit in DAY:
                p = span(now + timedelta(1), now + timedelta(n or 1), "day" if (n or 1) == 1 else "span")
            elif unit in ("quarter", "timahi", "तिमाही"):
                a = back(date(now.year, (now.month - 1) // 3 * 3 + 1, 1), -3)
                p = span(a, back(a, -3) - timedelta(1))
            elif unit in MONTHS and not n:
                m = MONTHS[unit]
                y = year_at(k + 1)
                p = month(now.year + (m <= now.month), m) if not y else None
            if p:
                put(p, k - i + 1)
                continue
        # q1 to q4 of the financial year
        if (q := re.fullmatch(r"q([1-4])", t)):
            y = year_at(i + 1)
            s = date((y[1] if y else fy_of(now)), 4, 1)
            a = back(s, -3 * (int(q[1]) - 1))
            put(span(a, back(a, -3) - timedelta(1)), 1 + bool(y))
            continue
        out.append(t)
        i += 1
    # "Winter donation last year": the winter of that year, not two periods
    seasons = [t["time"] for t in out if isinstance(t, dict) and "season" in t.get("time", {})]
    years = [t for t in out if isinstance(t, dict) and "time" in t and t["time"]["size"] == "year"]
    for s in seasons:
        a, b = s.pop("season")
        if len(years) == 1 and len(seasons) == 1 and re.fullmatch(r"\d{4}-\d\d", years[0]["time"]["label"] or ""):
            y = int(years[0]["time"]["from"][:4])
            s["from"], s["to"] = f"{y}-{a:02d}-01", f"{y + (b < a)}-{b:02d}-{calendar.monthrange(y + (b < a), b)[1]}"
            out.remove(years[0])
    return _join(out, now)


def _join(toks, now):
    """from X to Y, between X and Y, since X, before X"""
    out, i = [], 0
    is_time = lambda x: isinstance(x, dict) and "time" in x
    # "difference between X and Y" compares two periods; "between X and Y" is one
    apart = any(isinstance(t, str) and re.match(r"differ|diff$|compar|vs$|versus|farak|farq|fark|antar|tulna|muq|muk|अंतर|फर्क|तुलना|मुकाबल|change|growth|increas|decreas|rise$|rose$|fell$|drop|badh|ghat|बढ|घट", t) for t in toks)
    link = {"to", "till", "until", "upto", "tak", "se", "तक", "से", "and", "aur", "और", "-"}
    while i < len(toks):
        x = toks[i]
        if is_time(x) and i + 2 < len(toks) and isinstance(toks[i + 1], str) and toks[i + 1] in link and is_time(toks[i + 2]):
            a, b, prev = x["time"], toks[i + 2]["time"], out[-1] if out else ""
            joins = toks[i + 1] not in ("and", "aur", "और") or prev in ("between", "beech", "बीच") or i + 3 < len(toks) and toks[i + 3] in ("ke", "beech", "के", "बीच")
            if joins and not (apart and toks[i + 1] in ("and", "aur", "और", "to", "se", "से")):
                # "april to june 2025": the year belongs to both
                if a["size"] == "month" and b["size"] == "month" and a["from"] > b["from"]:
                    a = month(int(b["from"][:4]) - (a["from"][5:7] > b["from"][5:7]), int(a["from"][5:7]))
                elif a["size"] == b["size"] == "month" and int(b["from"][:4]) - int(a["from"][:4]) >= 1 and a["from"][5:7] <= b["from"][5:7]:
                    a = month(int(b["from"][:4]), int(a["from"][5:7]))
                while out and out[-1] in ("from", "between", "beech"):
                    out.pop()
                i += 3
                while i < len(toks) and toks[i] in ("ke", "beech", "tak", "के", "बीच", "तक"):
                    i += 1
                out.append({"time": {"from": min(a["from"], b["from"]), "to": max(a["to"], b["to"]), "label": None, "size": "span"}})
                continue
        if is_time(x):
            prev, nxt = out[-1] if out else "", toks[i + 1] if i + 1 < len(toks) else ""
            if apart and prev == "from" and nxt == "to":
                out.pop()
                prev = ""
            nx2 = toks[i + 2] if i + 2 < len(toks) else ""
            p = x["time"]
            if prev in ("since", "after") or prev == "from" or nxt in ("onwards", "se", "से") and nx2 not in ("pehle", "पहले", "zyada", "jyada", "jada", "jyda", "adhik", "kam", "behtar", "ज्यादा", "अधिक", "कम", "बेहतर", "badha", "बढा", "बढ़ा") or nxt in ("ke", "के") and nx2 in ("baad", "बाद"):
                start = p["from"] if prev != "after" and nx2 not in ("baad", "बाद") else (date.fromisoformat(p["to"]) + timedelta(1)).isoformat()
                prev in ("since", "after", "from") and out.pop()
                i += 1 + (nxt in ("onwards", "se", "से")) + 2 * (nx2 in ("baad", "बाद"))
                out.append({"time": {"from": start, "to": now.isoformat(), "label": None, "size": "span"}})
                continue
            if apart and prev == "to":
                out.pop()
                out.append(x)
                i += 1
                continue
            if prev in ("before", "until", "till", "upto", "to") or nxt in ("tak", "तक") or nxt in ("se", "से") and nx2 in ("pehle", "पहले"):
                before = prev == "before" or nx2 in ("pehle", "पहले")
                e = (date.fromisoformat(p["from"]) - timedelta(1)).isoformat() if before else p["to"]
                prev in ("before", "until", "till", "upto", "to") and out.pop()
                i += 1 + (nxt in ("tak", "तक")) + 2 * (nx2 in ("pehle", "पहले"))
                out.append({"time": {"from": None, "to": e, "label": None, "size": "span"}})
                continue
        out.append(x)
        i += 1
    return out, [t["time"] for t in out if is_time(t)]
