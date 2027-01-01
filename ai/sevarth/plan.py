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

    def __init__(self, d, today: str, w: str = "", a: list = (), key: str = "item", col: str = "SUM(quantity)"):
        self.now = no(today)
        self.by, self.first = {}, {}
        for i, m, q in d.rows(f"SELECT {key}, month, {col} FROM sent{w} GROUP BY 1, 2", a)[1]:
            self.by.setdefault(i, {})[no(m)] = q or 0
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


def show(a, stock: bool) -> dict:
    """a: ahead.Ahead. Month by month: with stock how much to keep, without how much will be given."""
    me, t, h, f, items, months = a.me, a.t, a.h, a.f, a.kept if stock else a.items, a.months
    if stock and "place" in a.p.where:
        h = a.all
    if not items:
        return a.nothing()
    low = {(i, m): nice(a.safe(i, m, h)) for i in items for m in months}
    top = {(i, m): max(low[i, m], nice(a.safe(i, m, h) + a.usual(i, m + 1, h))) for i in items for m in months}
    exp = {(i, m): nice(a.usual(i, m, h)) for i in items for m in months}
    say, span = a.month, a.label()
    worth = lambda x, m: sum(a.worth(i, x[i, m]) for i in items)
    lines = []

    if len(items) == 1:
        i = items[0]
        total = sum(exp[i, m] for m in months)
        if stock:
            lines.append(t(f"**{i}: how many to keep in stock**, {span}:", f"**{me.name('item', i)}: स्टॉक में कितने रखें**, {span}:"))
            lines += [f"- {say(m)}: " + (t(f"at least **{f(low[i, m])}**, at most **{f(top[i, m])}**", f"कम से कम **{f(low[i, m])}**, ज्यादा से ज्यादा **{f(top[i, m])}**") if top[i, m] > low[i, m] else t(f"about **{f(low[i, m])}**", f"करीब **{f(low[i, m])}**")) for m in months if top[i, m]]
            none = [m for m in months if not top[i, m]]
            none and lines.append(t("No stock needed: ", "स्टॉक की जरूरत नहीं: ") + ", ".join(say(m) for m in none) + ".")
        else:
            lines.append(t(f"**{i}: about {f(nice(total))} will probably be needed**, {span}:", f"**{me.name('item', i)}: शायद करीब {f(nice(total))} चाहिए**, {span}:"))
            if len(months) > 1:
                lines += [f"- {say(m)}: " + (t(f"about **{f(exp[i, m])}**", f"करीब **{f(exp[i, m])}**") if exp[i, m] else t("usually none", "आम तौर पर कुछ नहीं")) + (t(f", up to {f(low[i, m])} if many ask", f", ज्यादा मांग हो तो {f(low[i, m])} तक") if low[i, m] > exp[i, m] else "") for m in months if low[i, m]]
                none = [m for m in months if not low[i, m]]
                none and lines.append(t("Probably nothing in: ", "शायद कुछ नहीं: ") + ", ".join(say(m) for m in none) + ".")
            elif low[i, months[0]] > total:
                lines.append(t(f"Up to {f(low[i, months[0]])} if many ask.", f"ज्यादा मांग हो तो {f(low[i, months[0]])} तक।"))
            if i in a.have:
                lines.append(t(f"{f(a.have[i]) if a.have[i] else 'None'} in stock now.", f"अभी स्टॉक में {f(a.have[i])} हैं।"))
        if stock:
            own = a.d.one("SELECT minimum FROM stock WHERE item = ?", [i])
            lines.append(t(f"The minimum entered for this item in Master data is {f(own)}.", f"मास्टर डेटा में इस सामान का न्यूनतम {f(own)} लिखा है।") if own else t("You can enter a minimum for this item in Master data. Then the stock turns red when it is below.", "मास्टर डेटा में इस सामान का न्यूनतम लिख सकते हैं। फिर स्टॉक उससे कम होने पर लाल दिखेगा।"))
        last = [h.by.get(i, {}).get(m - 12, 0) if m - 12 < h.now else None for m in months]
        me.table((i if not me.hi else me.name("item", i)) + ", " + span, [(a.WORD["month"][me.hi], "text"), (t("Usually needed", "आम तौर पर चाहिए"), "qty")] + ([(t("Keep at least", "कम से कम रखें"), "qty"), (t("Keep at most", "ज्यादा से ज्यादा रखें"), "qty")] if stock else [(t("If many ask", "ज्यादा मांग हो तो"), "qty")]) + [(t("Given a year before", "एक साल पहले दिया"), "qty")],
                 [(say(m), exp[i, m], low[i, m], *([top[i, m]] if stock else []), last[k]) for k, m in enumerate(months)])
        me.out["value"] = [[name(m), *([low[i, m], top[i, m]] if stock else [exp[i, m]])] for m in months]
        me.chart("column", (t("How many to keep", "कितने रखें") if stock else t("Expected", "अनुमान")) + ": " + me.name("item", i), [say(m) for m in months],
                 {t("At least", "कम से कम"): [low[i, m] for m in months], t("At most", "ज्यादा से ज्यादा"): [top[i, m] for m in months]} if stock else {t("Expected", "अनुमान"): [exp[i, m] for m in months]}, False, True)
        nm = a.item(i)
        a.next(t(f"Forecast of {i} for next 6 months", f"अगले 6 महीने का {nm} का अनुमान") if stock else t(f"Minimum and maximum stock of {i} for each month", f"{nm} का हर महीने का न्यूनतम और अधिकतम स्टॉक"), t(f"When will {i} finish?", f"{nm} का स्टॉक कब खत्म होगा?"), t(f"How many {i} should we buy for the next 3 months?", f"अगले 3 महीने के लिए {nm} कितना मंगाना है?"))
    else:
        x1, x2 = (low, top) if stock else (exp, low)
        who = a.who()
        lines.append((t("**How much to keep in stock each month**", "**हर महीने स्टॉक में कितना रखें**") if stock else t("**What will probably be given each month**", "**हर महीने शायद कितना दिया जाएगा**")) + (f", {who}" if who else "") + f", {span}:")
        for m in months:
            a1, a2 = sum(x1[i, m] for i in items), sum(x2[i, m] for i in items)
            if not a2 or not stock and not round(a1):
                lines.append(f"- {say(m)}: " + t("nothing", "कुछ नहीं"))
            elif stock:
                lines.append(f"- {say(m)}: " + t(f"at least **{f(a1)}**, at most **{f(a2)}** pieces", f"कम से कम **{f(a1)}**, ज्यादा से ज्यादा **{f(a2)}** नग") + (f" ({a.rs(worth(x1, m))} – {a.rs(worth(x2, m))})" if a.cash else ""))
            else:
                lines.append(f"- {say(m)}: " + t(f"about **{f(nice(a1))}** pieces", f"करीब **{f(nice(a1))}** नग") + (f" ({a.rs(worth(x1, m))})" if a.cash else ""))
        big = max(items, key=lambda i: sum(x1[i, m] for m in months))
        all_ = sum(x1.values())
        if all_ and sum(x1[big, m] for m in months) > .4 * all_:
            lines.append(t(f"Most of these pieces are {big}, so please see each item in the table below.", f"इनमें ज्यादातर {me.name('item', big)} है, इसलिए हर सामान नीचे तालिका में देखें।"))
        else:
            lines.append(t("Each item is in the table below.", "हर सामान नीचे तालिका में है।"))
        cell = lambda i, m: "–" if not x2[i, m] else f(x1[i, m]) if x1[i, m] == x2[i, m] else f"{f(x1[i, m])} – {f(x2[i, m])}"
        me.table((t("At least – at most to keep", "कम से कम – ज्यादा से ज्यादा") if stock else t("Usually – if many ask", "आम तौर पर – ज्यादा मांग हो तो")) + ", " + span, [(a.WORD["item"][me.hi], "text")] + ([(t("In stock now", "अभी स्टॉक में"), "qty")] if a.have else []) + [(say(m) if me.hi else f"{say(m)[:3]} {str(m // 12)[2:]}", "text") for m in months],
                 [(me.name("item", i), *([a.have.get(i)] if a.have else []), *(cell(i, m) for m in months)) for i in items])
        me.out["table"]["open"] = True
        me.out["value"] = [[name(m), sum(x1[i, m] for i in items), sum(x2[i, m] for i in items)] for m in months]
        shown = [[worth(x, m) if a.cash else sum(x[i, m] for i in items) for m in months] for x in (x1, x2)]        # in rupees no cheap item in great numbers hides the others
        me.chart("column", t("All items together", "सभी सामान मिलाकर") + (t(", rupees", ", रुपये") if a.cash else ""), [say(m) for m in months], {t("At least", "कम से कम") if stock else t("Usually", "आम तौर पर"): shown[0], t("At most", "ज्यादा से ज्यादा") if stock else t("If many ask", "ज्यादा मांग हो तो"): shown[1]}, a.cash, True)
        a.next(t("What should we buy now?", "अभी क्या क्या मंगाना है?"), t("Which items will finish first?", "कौन सा सामान सबसे पहले खत्म होगा?"), t("Budget for the next 6 months", "अगले 6 महीने का बजट"))

    if stock and months[0] == h.now:
        under = [(i, a.have[i], low[i, h.now], top[i, h.now]) for i in items if a.have[i] < low[i, h.now] and not a.odd(i)]
        if under and len(items) == 1:
            i, x, y, z = under[0]
            lines.insert(1, t(f"Now only **{f(x)}** are in stock, so get about **{f(nice(z - x))}** now.", f"अभी स्टॉक में सिर्फ **{f(x)}** हैं, इसलिए करीब **{f(nice(z - x))}** अभी मंगाएं।"))
        elif under:
            lines.append(t("**Too little in stock now:**", "**अभी स्टॉक में कम है:**"))
            lines += [t(f"- {i}: {f(x)} there, {f(y)} needed. Get about **{f(nice(z - x))}**.", f"- {me.name('item', i)}: {f(x)} हैं, {f(y)} चाहिए। करीब **{f(nice(z - x))}** मंगाएं।") for i, x, y, z in sorted(under, key=lambda r: r[1] / max(1, r[2]))[:10]]
    if stock:
        lines.append(t("At least = the most given in that month in the last 3 years, or half of a bigger month beside it. At most = also enough for the month after.", "कम से कम = पिछले 3 साल में उस महीने में सबसे ज्यादा जितना दिया, या पास के बड़े महीने का आधा। ज्यादा से ज्यादा = अगले महीने के लिए भी काफी।"))
    lines.append(a.trust(items))
    bad = [i for i in items if a.odd(i)]
    if bad:
        lines.append(t("Hard to guess, because they are given irregularly: ", "इनका अंदाजा मुश्किल है, ये नियमित नहीं दिए जाते: ") + ", ".join(me.name("item", i) for i in bad[:8]) + ".")
    a.have and me.link("stock")
    return me.say(*lines)
