"""Where could goods be given next, and what? Worked out from the entries of earlier years; the decision stays with people."""
import re
from datetime import date, timedelta

from . import when

GIVE = r"donat|\bgiv|\bsend|\bsent|distribut|\bhelp|\bserv|\bcamp|\bdrive\b|\bdaan\b|\bdan\b|\bden[ae]\b|\bdein\b|\bdenge\b|\bde\b|\bba+n?t|\bbhej|vitran|\bvisit|\bgo\b|दान|\bदे|बांट|बाँट|भेज|वितर|शिविर|जाना|जाएं"
MAY = r"\bto (?:give|send|donate|distribute|help|go)\b|\b(?:can|could|should|shall|may|might|will|would|plan\w*|suggest\w*|recommend\w*|advi[sc]e|best|chahiye|sakt[aie]|sake|karein|karen|kare|karenge|jaye|jaaye|dein|denge|sujhav|sala+h|yojana)\b|चाहिए|सकत|करें|दें|जाए|सुझाव|सलाह|योजना"
BUY = r"\b(?:buy|order\w*|purchase\w*|kharid\w*|mangan\w*|mangwan\w*|need\w*|stock|expected|forecast|estimate\w*|how (?:many|much)|kitn[aie]|price|rate|enter|report|see|find|run out|last)\b|खरीद|मंगा|स्टॉक|कितन|जरूरत"
PLACE = r"\b(?:where|whom|who|places?|villages?|towns?|cit(?:y|ies)|areas?|locations?|kahan|kaha|kahaan|kidhar|jagah\w*|kisko|kise|kis ko|gaon)\b|कहां|कहाँ|जगह|किसे|किसको|गांव"
ASK = r"\b(?:what|which|kya|kaun|kaunsa|konsa)\b|क्या|कौन"


def wanted(low: str, future: bool) -> bool:
    low = re.sub(r"\b(?:can|could|would|will) (?:you|u|i know)\b|\bplease\b", " ", low)
    if re.search(BUY, low) or not future and re.search(r"\b(?:did|gave|went|was|were|has|have|gay[aie]|diy[ae]|di|tha|thi)\b|गया|गई|गए|दिया|दी\b|था|थी", low):
        return False
    if re.search(r"\b(?:suggest\w*|recommend\w*|sujhav)\b|सुझाव", low) and re.search(f"{GIVE}|{PLACE}", low):
        return True
    return bool(re.search(GIVE, low)) and (future and bool(re.search(f"{PLACE}|{ASK}|{MAY}", low)) or bool(re.search(MAY, low) and re.search(f"{PLACE}|{ASK}", low)))


def window(times: list, today: date) -> dict:
    """The period the suggestion is for. "In February" means the next one; without a period it is next month."""
    for t in times:
        if t["from"] and t["from"] > today.isoformat():
            return t
    for t in times:
        if t["size"] == "month":
            m = int(t["from"][5:7])
            return when.month(today.year + (m < today.month), m)
    n = when.back(today, -1)
    return when.month(n.year, n.month)


def months(t: dict) -> list:
    a, b = date.fromisoformat(t["from"]), date.fromisoformat(t["to"])
    out = []
    while a <= b and len(out) < 12:
        out.append(a.month)
        a = (a.replace(day=1) + timedelta(32)).replace(day=1)
    return sorted(set(out))


def years(me, n) -> str:
    return f"{n} year{'s' * (n != 1)}"


def run(me, p) -> dict:
    """me: the Answer"""
    d, today = me.d, date.fromisoformat(me.d.today)
    t = window(p.times, today)
    ms, whole = months(t), len(months(t)) > 9
    p.times = [t]
    p.side, p.measure, p.extra = "sent", "quantity", {}
    when_ = me.period([t])
    at = f"CAST(substr(date, 6, 2) AS INTEGER) IN ({', '.join(map(str, ms))})"
    w, a = me.where(p, [])
    base = f"FROM sent{w}{' AND' if w else ' WHERE'} place <> 'Not recorded' AND date <= '{today.isoformat()}'"
    have = dict(d.rows("SELECT item, in_stock FROM stock WHERE active = 1")[1]) if d.has("stock") else {}
    lines = []

    if p.group == "item":
        rows = d.rows(f"SELECT item, COUNT(DISTINCT fy) y, SUM(quantity) * 1.0 / COUNT(DISTINCT fy), MAX(date) {base} AND {at} GROUP BY item ORDER BY y DESC, 3 DESC", a)[1]
        season = len(rows) > 2 or whole
        if not season:      # too little at this time of the year, so the whole year counts
            rows = d.rows(f"SELECT item, COUNT(DISTINCT fy) y, SUM(quantity) * 1.0 / COUNT(DISTINCT fy), MAX(date) {base} GROUP BY item ORDER BY y DESC, 3 DESC", a)[1]
        if have:
            rows = [r for r in rows if r[0] in have]
        me.out["value"] = [[r[0], round(r[2])] for r in rows]
        if not rows:
            return me.say(me.t("There are no earlier entries to suggest something from.", "सुझाव देने के लिए पुरानी एंट्रियां नहीं हैं।"))
        who = me.of({"place": p.where["place"]}) if p.where.get("place") else ""
        lines.append(me.t(f"For **{when_}**{f' in {who}' if who else ''} I would look at these goods, which were given {'at this time ' if season else ''}in earlier years:", f"**{when_}**{f' में {who}' if who else ''} के लिए यह सामान देखें, जो पिछले सालों में {'इसी समय ' if season else ''}दिया गया:"))
        for i, y, q, last in rows[:5]:
            s = f"- {me.name('item', i)}: " + me.t(f"given in {years(me, y)}, about {me.f(round(q), p, False)} each time", f"{y} साल दिया, हर बार करीब {me.f(round(q), p, False)}")
            if i in have:
                s += me.t(f"; **{me.f(have[i], p, False)}** in stock", f"; स्टॉक में **{me.f(have[i], p, False)}**") + (me.t(", not enough", ", काफी नहीं") if have[i] < q else "")
            lines.append(s)
        cols = [(me.t("Item", "सामान"), "text"), (me.t("Years given", "कितने साल दिया"), "qty"), (me.t("Usual quantity", "आम तौर पर संख्या"), "qty"), (me.t("Last given", "आखिरी बार"), "text")] + ([(me.t("In stock", "स्टॉक में"), "qty")] if have else [])
        me.table(me.t("Goods for ", "सामान, ") + when_, cols, [(me.name("item", i), y, round(q), me.day(last)) + ((have.get(i),) if have else ()) for i, y, q, last in rows])
        have and me.link("stock")
    else:
        p.group = "place"
        usual = d.rows(f"SELECT place, COUNT(DISTINCT fy) y, SUM(quantity) * 1.0 / COUNT(DISTINCT fy) q, MAX(date) {base} AND {at} GROUP BY place ORDER BY y DESC, q DESC", a)[1]
        every = d.rows(f"SELECT place, COUNT(DISTINCT id) n, MAX(date) {base} GROUP BY place", a)[1]
        season = bool(usual)
        if not season:
            usual = d.rows(f"SELECT place, COUNT(DISTINCT fy) y, SUM(quantity) * 1.0 / COUNT(DISTINCT fy) q, MAX(date) {base} GROUP BY place ORDER BY y DESC, q DESC", a)[1]
        last = {r[0]: r[2] for r in every}
        often = [r for r in usual if r[1] > 1]
        top = (often if len(often) > 2 else usual)[:5]
        # Places that were served more than once and then not for a year
        long = sorted((r for r in every if r[1] > 1 and r[0] not in {x[0] for x in top} and r[2] < (today - timedelta(365)).isoformat()), key=lambda r: -r[1])
        never = [n for n in d.list("SELECT name FROM names WHERE kind = 'place' AND active = 1") if n not in last and n != "Not recorded"] if not me.info.get("own") else []
        me.out["value"] = [[r[0], round(r[2])] for r in top]
        if not (top or long or never):
            return me.say(me.t("There are no earlier entries to suggest something from.", "सुझाव देने के लिए पुरानी एंट्रियां नहीं हैं।"))
        what = me.of({k: v for k, v in p.where.items() if k != "place"})
        lines.append(me.t(f"Suggestions for **{when_}**{f', {what}' if what else ''}:", f"**{when_}**{f', {what}' if what else ''} के लिए सुझाव:"))
        rows = []
        if top:
            lines.append(me.t("**Places that usually get goods " + ("every year" if whole else "at this time" if season else "at other times of the year") + "**", "**जिन जगहों को " + ("हर साल" if whole else "इस समय" if season else "साल के दूसरे समय") + " आम तौर पर सामान जाता है**"))
            lines += [f"- {me.name('place', n)}: " + me.t(f"{years(me, y)}, about {me.f(round(q), p)} each year", f"{y} साल, हर साल करीब {me.f(round(q), p)}") for n, y, q, _ in top]
            rows += [(me.name("place", n), me.t("usual at this time", "इस समय आम तौर पर") if season else me.t("served before", "पहले दिया गया"), y, round(q), me.day(last[n])) for n, y, q, _ in usual[:30]]
        if long:
            lines.append(me.t("**Waiting for more than a year**", "**एक साल से ज्यादा से कुछ नहीं मिला**"))
            lines += [f"- {me.name('place', n)}: " + me.t(f"last on {me.day(x)}", f"आखिरी बार {me.day(x)}") for n, _, x in long[:4]]
            shown = {r[0] for r in rows}
            rows += [(me.name("place", n), me.t("waiting for over a year", "एक साल से ज्यादा हुआ"), None, None, me.day(x)) for n, _, x in long if me.name("place", n) not in shown]
        if never:
            lines.append(me.t(f"**Never served so far:** {', '.join(never[:4])}" + (f" and {len(never) - 4} more." if len(never) > 4 else "."), f"**अब तक कभी नहीं दिया:** {', '.join(me.name('place', n) for n in never[:4])}" + (f" और {len(never) - 4} और।" if len(never) > 4 else "।")))
            rows += [(me.name("place", n), me.t("never served", "कभी नहीं दिया"), None, None, "") for n in never]
        if have and not p.where.get("item"):
            goods = [r for r in d.rows(f"SELECT item, COUNT(DISTINCT fy) y, SUM(quantity) {base} AND {at} GROUP BY item ORDER BY y DESC, 3 DESC", a)[1] if have.get(r[0], 0) > 0][:3]
            goods and lines.append(me.t("**Goods for this time that are in stock:** ", "**इस समय का सामान जो स्टॉक में है:** ") + ", ".join(f"{me.name('item', i)} ({me.f(have[i], p, False)})" for i, *_ in goods) + ".")
        me.table(me.t("Places for ", "जगहें, ") + when_, [(me.t("Place", "जगह"), "text"), (me.t("Why", "क्यों"), "text"), (me.t("Years served", "कितने साल दिया"), "qty"), (me.t("Usual quantity", "आम तौर पर संख्या"), "qty"), (me.t("Last given", "आखिरी बार"), "text")], rows)
    lines.append(me.t("This comes only from earlier entries. Who needs help most, you know better.", "यह सिर्फ पुरानी एंट्रियों से है। किसे सबसे ज्यादा जरूरत है, यह आप बेहतर जानते हैं।"))
    return me.say(*lines)
