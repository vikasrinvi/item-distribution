"""What will be needed month by month, and how much to keep in stock for it: the least and the most.

History is short (a few years), and the same goods go out a month earlier or later each year. So no clever curve: a month is
looked at in up to three earlier years, together with the months beside it. tried() tests the rule on the past, and the
answer says how well it did.
"""
import re
from datetime import date

from . import when

LEVEL = r"\bmin(?:imum)?\b|\bmax(?:imum)?\b|safety stock|buffer|re-?order|stock levels?|ideal stock|optimum|optimal|right stock|kam se kam|zyada se zyada|jyada se jyada|ny?unt+am|adhikt+am|न्यूनतम|अधिकतम|कम से कम|ज्यादा से ज्यादा"
HOLD = r"stock|keep|kept|store|hold|maintain|inventory|rakh|godown|have ready|स्टॉक|रख"
SHOULD = r"should|\bmust\b|month|\bplan|recommend|suggest|ideal|optim|chahiye|need|mahin|each|every|next|this year|coming|forecast|is saal|har\b|चाहिए|महीन|हर|इस साल|अगल"
AHEAD = r"forecast|predict|projection|projected|expected?\b|estimate|anuman|andaz|will (?:we|be|i)|(?:we|i) will|going to (?:need|give|donate|require|use|distribute)|lag(?:ega|egi|enge)|padeg[aie]|chahiye ho|requirement|demand|अनुमान|लगेग|लगेंग|पड़?ेग|जरूरत"
MONTHLY = r"month|mahin|mahwar|महीन|माहवार|मासिक"
CLEAR = r"safety stock|buffer stock|re-?order (?:level|point)|(?:ideal|optimum|optimal|right) stock|\bmin(?:imum)?\b(?:(?!which).)*\bmax(?:imum)?\b.*\b(?:stock|level)|\bmax(?:imum)?\b(?:(?!which).)*\bmin(?:imum)?\b.*\b(?:stock|level)|how (?:much|many)\b.*\bto (?:stock|keep|hold)\b"
ONE = r"^(?!.*\b(?:which|what item|has|have|kis|kaun|kiska)\b).*(?:\b(?:min|minimum|max|maximum)\b (?:\w+ )?stock|stock (?:\w+ )?\b(?:min|minimum|max|maximum)\b)"
MANY = r"how (?:much|many) (?:stock|goods|of each)?.*should (?:we|i) (?:keep|hold|store|stock|have)|kitna (?:\w+ ){0,3}(?:stock|maal) rakh|कितना (?:\S+ ){0,3}(?:स्टॉक|माल) रख"


def levels(low: str, named: bool = False) -> bool:
    return bool(re.search(CLEAR, low) or named and re.search(ONE, low) or re.search(LEVEL, low) and re.search(HOLD, low) and re.search(SHOULD, low) or re.search(MANY, low))


def wanted(low: str, future: bool) -> bool:
    """Does the question want figures of the months to come? Orders and "how long does it last" stay with the outlook."""
    if re.search(r"\b(?:last|lasts|run out|runs out|finish|khatam|order|buy|purchase|accuracy|reliable|how does|where|who|whom|places?|kahan|kaha|kisko|kise|vehicle|driver)\b|कहां|कहाँ|किसे|किसको|मंगा|खत्म|कब तक|kab tak|mangan|mangwan", low):
        return False
    return bool(re.search(AHEAD, low) and (re.search(MONTHLY, low) or future))


def no(x: str) -> int:
    return int(x[:4]) * 12 + int(x[5:7]) - 1


def name(n: int) -> str:
    return f"{n // 12}-{n % 12 + 1:02d}"


class Months:
    """Quantity of each item in each month, and what the months before say about a month to come."""

    def __init__(self, d, today: str, w: str = "", a: list = ()):
        self.now = no(today)
        self.by, self.first = {}, {}
        for i, m, q in d.rows(f"SELECT item, month, SUM(quantity) FROM sent{w} GROUP BY item, month", a)[1]:
            self.by.setdefault(i, {})[no(m)] = q
        self.start = min((min(v) for v in self.by.values()), default=self.now)
        for i, v in self.by.items():
            self.first[i] = min(v)

    def past(self, i: str, n: int, known: int) -> list:
        """The same month in up to three earlier years, the newest first, from what was known before the month "known"."""
        v, n0, out = self.by.get(i, {}), n, []
        while n0 >= known:
            n0 -= 12
        for k in range(3):
            m = n0 - 12 * k
            # A season before the item was first given says nothing about it
            if m >= max(self.start, self.first.get(i, 10 ** 6) - 3):
                out.append(v.get(m, 0))
        return out

    def usual(self, i: str, n: int, known: int) -> float:
        """The newest year counts three times, the one before twice."""
        h = self.past(i, n, known)
        return sum(q * w for q, w in zip(h, (3, 2, 1))) / sum((3, 2, 1)[:len(h)]) if h else 0

    def least(self, i: str, n: int, known: int) -> float:
        side = [max(self.past(i, n + k, known) or [0]) / 2 for k in (-1, 1)]
        return max([*self.past(i, n, known), *side])

    def most(self, i: str, n: int, known: int) -> float:
        """Also what is usually needed in the month after, so that there is time to order."""
        return self.least(i, n, known) + self.usual(i, n + 1, known)

    def alive(self, i: str) -> bool:
        return any(m > self.now - 24 for m, q in self.by.get(i, {}).items() if q)

    def tried(self, i: str):
        """(months with goods given, those the least would have covered, pieces given, pieces covered) in the last 24 months."""
        n = ok = all_ = got = 0
        for m in range(self.now - 24, self.now):
            q = self.by.get(i, {}).get(m, 0)
            if q > 0 and self.past(i, m, m):
                x = self.least(i, m, m)
                n, ok, all_, got = n + 1, ok + (x >= q), all_ + q, got + min(q, x)
        return n, ok, all_, got


def nice(x: float) -> int:
    """Rounded to what one would order: 1,687 becomes 1,700."""
    x = round(x)
    return x if x < 20 else int(-(-x // 5) * 5) if x < 200 else int(-(-x // 10) * 10) if x < 1000 else int(-(-x // 50) * 50) if x < 10000 else int(-(-x // 500) * 500)


def window(times: list, today: str):
    """The months asked for, as numbers; and whether that was "this year", which means the 12 months from now."""
    now = no(today)
    for t in times:
        if t["to"] and t["to"] >= today and t["from"] and (t["from"] > today or t["size"] not in ("year", "month")):
            a = max(now, no(t["from"]))
            return list(range(a, min(no(t["to"]), a + 11) + 1)), False
    for t in times:
        if t["size"] == "month" and t["from"]:
            m = no(t["from"])
            while m < now:
                m += 12
            return [m], False
    return list(range(now, now + 12)), any(t["size"] == "year" for t in times)


def run(me, p) -> dict:
    from .answer import WORD
    d, t = me.d, me.t
    f = lambda n: me.f(n, _Count(), False)
    stock = bool(p.extra.get("levels"))
    if me.info.get("own") or stock and not d.has("stock"):
        me.out["denied"] = True
        return me.say(t("You do not have the right to see the whole stock. Please ask your manager.", "आपको पूरा स्टॉक देखने का अधिकार नहीं है। कृपया अपने मैनेजर से पूछें।"))
    w, a = me.where(type(p)(**{**p.state(), "side": "sent", "times": [], "extra": {}}), [])
    if stock and "place" in p.where:       # the store is one, whoever gets the goods
        w, a = "", []
    h = Months(d, d.today, w, a)
    months, year = window(p.times, d.today)
    have = {r[0]: (r[1], r[2]) for r in d.rows("SELECT item, in_stock, price FROM stock WHERE active = 1")[1]} if d.has("stock") else {}
    asked = set(h.by) if w else None
    items = [i for i in ([*have] if stock else list(dict.fromkeys([*have, *h.by]))) if (asked is None or i in asked)]
    rest = [i for i in items if not h.alive(i)]
    items = [i for i in items if h.alive(i)]
    if not items:
        old = []
        for i in rest:
            v = h.by.get(i, {})
            if v:
                top_ = max(v, key=v.get)
                old.append(t(f"- {i}: last given in {me.name('month', name(max(v)))}; the biggest month was {me.name('month', name(top_))} with {f(v[top_])}", f"- {me.name('item', i)}: आखिरी बार {me.name('month', name(max(v)))} में दिया; सबसे बड़ा महीना {me.name('month', name(top_))}, {f(v[top_])}"))
        return me.say(t("Nothing of this was given in the last two years, so I cannot estimate it honestly.", "पिछले दो साल में इसमें से कुछ नहीं दिया गया, इसलिए सही अनुमान नहीं लगा सकता।"), *old, t("If such a donation is planned again, take the biggest month as a guide.", "अगर ऐसा दान फिर से करना है, तो सबसे बड़े महीने को आधार मानें।") if old else "")
    given = {i: h.by.get(i, {}).get(h.now, 0) for i in items}       # already out of the store in the running month
    left = lambda i, m, x: max(0, x - given[i]) if m == h.now else x
    low = {(i, m): nice(left(i, m, h.least(i, m, h.now))) for i in items for m in months}
    top = {(i, m): max(low[i, m], nice(left(i, m, h.most(i, m, h.now)))) for i in items for m in months}
    exp = {(i, m): nice(left(i, m, h.usual(i, m, h.now))) for i in items for m in months}
    say = lambda m: me.name("month", name(m))
    span = say(months[0]) + (f" – {say(months[-1])}" if len(months) > 1 else "")
    lines, cash = [], bool(me.info.get("values"))
    worth = lambda x, m: sum(x[i, m] * (have.get(i, (0, 0))[1] or 0) for i in items)
    rs = lambda n: t("Rs. ", "रु. ") + f(round(n, -3))

    if len(items) == 1:
        i = items[0]
        if stock:
            lines.append(t(f"**{i}: least and most to keep in stock**, {span}:", f"**{me.name('item', i)}: स्टॉक में कम से कम और ज्यादा से ज्यादा**, {span}:"))
            lines += [f"- {say(m)}: " + t(f"least **{f(low[i, m])}**, most **{f(top[i, m])}**", f"कम से कम **{f(low[i, m])}**, ज्यादा से ज्यादा **{f(top[i, m])}**") for m in months if top[i, m]]
            none = [m for m in months if not top[i, m]]
            none and lines.append(t("No stock needed: ", "स्टॉक की जरूरत नहीं: ") + ", ".join(say(m) for m in none) + ".")
        else:
            lines.append(t(f"**{i}: about {f(sum(exp[i, m] for m in months))} expected**, {span}:", f"**{me.name('item', i)}: करीब {f(sum(exp[i, m] for m in months))} का अनुमान**, {span}:"))
            lines += [f"- {say(m)}: " + t(f"about **{f(exp[i, m])}**", f"करीब **{f(exp[i, m])}**") + (t(f", up to {f(low[i, m])}", f", ज्यादा से ज्यादा {f(low[i, m])}") if low[i, m] > exp[i, m] else "") for m in months if low[i, m]]
            none = [m for m in months if not low[i, m]]
            none and lines.append(t("Nothing expected: ", "कुछ अनुमान नहीं: ") + ", ".join(say(m) for m in none) + ".")
        if stock:
            own = d.one("SELECT minimum FROM stock WHERE item = ?", [i])
            lines.append(t(f"The minimum entered for this item in Master data is {f(own)}.", f"मास्टर डेटा में इस सामान का न्यूनतम {f(own)} लिखा है।") if own else t("No minimum is entered for this item yet. You can enter one in Master data, then the stock turns red below it.", "इस सामान का न्यूनतम अभी नहीं लिखा है। मास्टर डेटा में लिख सकते हैं, फिर स्टॉक उससे कम होने पर लाल दिखेगा।"))
        last = [h.by.get(i, {}).get(m - 12, 0) if m - 12 < h.now else None for m in months]
        me.table((i if not me.hi else me.name("item", i)) + ", " + span, [(WORD["month"][me.hi], "text"), (t("Expected", "अनुमान"), "qty")] + ([(t("Least in stock", "कम से कम स्टॉक"), "qty"), (t("Most in stock", "ज्यादा से ज्यादा स्टॉक"), "qty")] if stock else [(t("Up to", "ज्यादा से ज्यादा"), "qty")]) + [(t("Given a year before", "एक साल पहले दिया"), "qty")],
                 [(say(m), exp[i, m], low[i, m], *([top[i, m]] if stock else []), last[k]) for k, m in enumerate(months)])
        me.out["value"] = [[name(m), *([low[i, m], top[i, m]] if stock else [exp[i, m]])] for m in months]
        if len(months) > 1:
            me.out["chart"] = {"kind": "column", "title": (t("Least and most to keep", "कम से कम और ज्यादा से ज्यादा") if stock else t("Expected", "अनुमान")) + ": " + me.name("item", i), "labels": [say(m) for m in months],
                               "series": {t("Least", "कम से कम"): [low[i, m] for m in months], t("Most", "ज्यादा से ज्यादा"): [top[i, m] for m in months]} if stock else {t("Expected", "अनुमान"): [exp[i, m] for m in months]}, "money": False, "time": True}
    else:
        x1, x2 = (low, top) if stock else (exp, low)
        lines.append(t(f"**How much to keep in stock, month by month**, {span}, all {len(items)} items together:", f"**हर महीने स्टॉक में कितना रखें**, {span}, सभी {len(items)} सामान मिलाकर:") if stock else t(f"**Expected to be given, month by month**, {span}, all {len(items)} items together:", f"**हर महीने कितना दिया जाएगा, अनुमान**, {span}, सभी {len(items)} सामान मिलाकर:"))
        for m in months:
            a1, a2 = sum(x1[i, m] for i in items), sum(x2[i, m] for i in items)
            if not a2:
                lines.append(f"- {say(m)}: " + t("nothing", "कुछ नहीं"))
            elif stock:
                lines.append(f"- {say(m)}: " + t(f"least **{f(a1)}**, most **{f(a2)}**", f"कम से कम **{f(a1)}**, ज्यादा से ज्यादा **{f(a2)}**") + (f" ({rs(worth(x1, m))} – {rs(worth(x2, m))})" if cash else ""))
            else:
                lines.append(f"- {say(m)}: " + t(f"about **{f(a1)}**, up to {f(a2)}", f"करीब **{f(a1)}**, ज्यादा से ज्यादा {f(a2)}") + (f" ({t('about', 'करीब')} {rs(worth(x1, m))})" if cash else ""))
        big = max(items, key=lambda i: sum(x1[i, m] for m in months))
        most = sorted(items, key=lambda i: -sum(x1[i, m] for m in months))[:5]
        if not stock and len(items) > 5:
            lines.append(t("Needed most: ", "सबसे ज्यादा जरूरत: ") + ", ".join(f"**{me.name('item', i)}** ({f(sum(x1[i, m] for m in months))})" for i in most if any(x1[i, m] for m in months)) + ".")
        all_ = sum(x1.values())
        if all_ and sum(x1[big, m] for m in months) > .4 * all_:
            lines.append(t(f"{big} alone is {100 * sum(x1[big, m] for m in months) / all_:.0f}% of these pieces, so look at each item for itself in the table below.", f"इन नगों में {100 * sum(x1[big, m] for m in months) / all_:.0f}% अकेले {me.name('item', big)} है, इसलिए नीचे तालिका में हर सामान अलग से देखें।"))
        else:
            lines.append(t("Each item for itself is in the table below.", "हर सामान का अलग हिसाब नीचे तालिका में है।"))
        cell = lambda i, m: "–" if not x2[i, m] else f"{f(x1[i, m])} – {f(x2[i, m])}"
        me.table((t("Least – most to keep", "कम से कम – ज्यादा से ज्यादा") if stock else t("Expected – at most", "अनुमान – ज्यादा से ज्यादा")) + ", " + span, [(WORD["item"][me.hi], "text")] + ([(t("In stock now", "अभी स्टॉक में"), "qty")] if have else []) + [(say(m) if me.hi else f"{say(m)[:3]} {str(m // 12)[2:]}", "text") for m in months],
                 [(me.name("item", i), *([have.get(i, (None,))[0]] if have else []), *(cell(i, m) for m in months)) for i in items])
        me.out["table"]["open"] = True
        me.out["value"] = [[name(m), sum(x1[i, m] for i in items), sum(x2[i, m] for i in items)] for m in months]
        shown = [[worth(x, m) if cash else sum(x[i, m] for i in items) for m in months] for x in (x1, x2)]        # in rupees no cheap item in great numbers hides the others
        if len(months) > 1:
            me.out["chart"] = {"kind": "column", "title": t("All items together", "सभी सामान मिलाकर") + (t(", rupees", ", रुपये") if cash else ""), "labels": [say(m) for m in months], "series": {t("Least", "कम से कम") if stock else t("Expected", "अनुमान"): shown[0], t("Most", "ज्यादा से ज्यादा"): shown[1]}, "money": cash, "time": True}

    got = {i: h.tried(i) for i in items}
    bad = [i for i, x in got.items() if x[2] and x[3] < .6 * x[2]]
    if stock and months[0] == h.now:
        under = [(i, have[i][0], low[i, h.now], top[i, h.now]) for i in items if have[i][0] < low[i, h.now] and i not in bad]
        over = [(i, have[i][0], max(top[i, m] for m in months)) for i in items if len(months) > 11 and have[i][0] > 1.2 * max(top[i, m] for m in months)]
        if under:
            lines.append(t("**Below the least for this month:**", "**इस महीने के लिए कम है:**"))
            lines += [t(f"- {i}: {f(x)} in stock, least {f(y)}. Get about **{f(nice(z - x))}** to reach the most.", f"- {me.name('item', i)}: स्टॉक में {f(x)}, कम से कम {f(y)} चाहिए। पूरा करने के लिए करीब **{f(nice(z - x))}** मंगाएं।") for i, x, y, z in sorted(under, key=lambda r: r[1] / max(1, r[2]))[:10]]
        if over:
            lines.append(t("**More than any month needs, so order none now:** ", "**किसी भी महीने की जरूरत से ज्यादा है, अभी न मंगाएं:** ") + ", ".join(f"{me.name('item', i)} ({f(x)})" for i, x, _ in over) + ".")
    if year and months[0] == h.now and h.now % 12:
        lines.append(t("The months of this year that are over need no stock any more, so these are the 12 months from now.", "इस साल के बीते महीनों के लिए अब स्टॉक नहीं चाहिए, इसलिए यह अभी से 12 महीने का हिसाब है।"))
    if stock:
        lines.append(t("**Least** = the most that was given in that month in the last 3 years, or half of a stronger month beside it. **Most** = the least plus what is usually given in the month after.", "**कम से कम** = पिछले 3 साल में उस महीने में सबसे ज्यादा जितना दिया गया, या आसपास के बड़े महीने का आधा। **ज्यादा से ज्यादा** = कम से कम, और अगले महीने में आम तौर पर जितना दिया जाता है।"))
    n, ok, all_, part = (sum(x[k] for x in got.values()) for k in range(4))
    if n:
        what = t("this least stock", "इतना कम से कम स्टॉक") if stock else t("the upper figure", "ऊपर वाली संख्या")
        lines.append(t(f"**How sure is this?** Tested on the last 24 months, {what} would have been enough in {ok} of {n} months, and for {100 * part / all_:.0f}% of the pieces.", f"**यह कितना पक्का है?** पिछले 24 महीनों पर जांचा: {what} {n} में से {ok} महीनों में काफी होता, और {100 * part / all_:.0f}% नग के लिए।"))
        if bad and len(items) > 1:
            lines.append(t("Hard to predict, because they are given irregularly: ", "इनका अनुमान मुश्किल है, क्योंकि ये नियमित नहीं दिए जाते: ") + ", ".join(me.name("item", i) for i in bad) + t(". Ask before each big donation.", "। हर बड़े दान से पहले पूछ लें।"))
    else:
        lines.append(t("There is too little history to test this.", "इसे जांचने के लिए पुराना हिसाब बहुत कम है।"))
    if rest and len(items) > 1:
        lines.append(t("Left out, because nothing was given for two years: ", "छोड़े गए, क्योंकि दो साल से कुछ नहीं दिया: ") + ", ".join(me.name("item", i) for i in rest[:8]) + ".")
    have and me.link("stock")
    return me.say(*lines)


class _Count:
    measure, side = "quantity", "sent"
