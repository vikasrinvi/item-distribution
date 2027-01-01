"""Checks the register for what does not fit together: "is there any mismatch in the data?"."""
import re
import statistics as st

NOUN = r"sheets?\b|excel|workbook|import\w*|\bfile|\btabs?\b|\brows?\b|शीट|एक्सेल|इंपोर्ट|फाइल|data|entr(?:y|ies)|register|records?|stock|figures?|numbers?|gate pass(?:es)?|bills?|lines?|everything|anything|something|sab|sabhi|saari|hisab|डाटा|डेटा|एंट्र|रजिस्टर|स्टॉक|रिकॉर्ड|आंकड|सब|हिसाब|गेट पास"
WRONG = (r"mis+\s?-?mat?ch\w*|not match\w*|(?:do|does|is|are)(?:n'?t| not)? .*\b(?:match\w*|tally|tallie[sd]|agree)\b|tally|reconcil\w*|discrepanc\w*|inconsisten\w*|duplicat\w*|double entr\w*|errors?|mistakes?|incorrect|wrong|faults?|faulty|problems?|issues?|corrupt\w*|negative|minus stock|below zero"
         r"|galat\w*|galti\w*|gal+tiya\w*|gadba+d\w*|garba+d\w*|gad+bad\w*|milan|mel nahi|match nahi|farak|farq|antar hai|kami\b|dohr\w*|dupli\w*|गलत|गलति|गड़?बड|मिलान|मेल नहीं|मैच|त्रुटि|दोहर|डुप्लिकेट|मिसमैच|ऋणात्मक")
FINE = r"\b(?:correct|right|accurate|complete|clean|ok|okay|sahi|theek|thik|reliable)\b|सही|ठीक|पूरा"
LOOK = r"\b(?:check|verify|validate|audit|review|examine|test|cross ?check|janch\w*|jaanch\w*)\b|जांच|जाँच|चेक"
# Somebody who wants to repair, avoid or understand something is not asking for a check
OTHER = r"\b(?:how (?:to|do|can|should)|avoid|prevent|reduce|tips?|i (?:have )?(?:made|entered|did|saved)|what (?:to do|should)|fix|kaise|kya kare\w*|theek kar|sudhar\w*|physical|counting|goods arrive|quality of|answer|jawab|using|not working|upload|download|printer|computer)\b|कैसे|क्या करें|सुधार|जवाब|ठीक कर|गिनती"


def wanted(low: str) -> bool:
    if re.search(OTHER, low):
        return False
    noun = re.search(NOUN, low)
    if re.search(r"\bmatch (?:kar\w*|ho\w*|hai)\b|\bentered (?:\w+ )?(?:twice|double|again)|\b(?:enter\w*|entr\w+|saved|bhar\w*|एंट्री)\b.*(?:\btwice\b|\btwo times\b|\bsame\b|\bdo ba+r\b|दो बार)|(?:missing|incomplete|not filled|khali|adhur\w*) .*\b(?:data|entries|register)\b|\b(?:data|entries|register)\b.* (?:missing|incomplete|not filled|khali|adhur\w*)", low):
        return True
    return bool(re.search(r"mis+\s?-?mat?ch|discrepanc|duplicat|reconcil|मिसमैच|डुप्लिकेट", low)
                or noun and re.search(WRONG, low)
                or noun and re.search(FINE, low) and re.search(r"^\W*(?:is|are|does|do|kya|क्या|whether)\b|\?|\bhai\b|है", low) and re.search(r"data|entr|register|record|figures?|hisab|sab|everything|डाटा|डेटा|एंट्र|रजिस्टर|रिकॉर्ड|आंकड|हिसाब|सब", low)
                or re.search(LOOK, low) and re.search(r"\b(?:data|entries|register|records|hisab)\b|डाटा|डेटा|एंट्रिय|रजिस्टर|हिसाब", low))


def run(me, p) -> dict:
    """me: the Answer"""
    from . import sheet
    from .answer import WORD
    if p.extra.get("sheet") and me.d.has("sheet_rows"):
        return sheet.run(me, p)
    found = sheet.places(me.d)
    d, t, day, name = me.d, me.t, me.day, me.name
    f = lambda n: me.f(n, _Count(), False)
    wrong, doubt, rows, ids = [], [], [], []
    w, a = me.where(p)
    and_ = f"{w}{' AND' if w else ' WHERE'}"
    goods = {k: v for k, v in p.where.items() if k in ("item", "category", "department")}
    # Entries of other people are hidden from this user, so nothing can be said about sums
    whole = not me.info.get("own") and not p.times and set(p.where) == set(goods)

    def row(what, side, r):
        """r: date, vr, place or party, item, quantity, id, and what is odd about it"""
        rows.append((what, day(r[0]), r[1] or "", r[2] or "", name("item", r[3]), r[4], r[6]))
        ids.append([side, r[5]])

    # ---------- what cannot be right ----------
    gw, ga = me.where(type(p)(**{**p.state(), "where": goods, "times": []}), [], table="stock") if d.has("stock") else ("", [])
    items = d.list(f"SELECT item FROM stock{gw}", ga) if d.has("stock") else []
    if whole and items:
        have = dict(d.rows("SELECT item, in_stock FROM stock")[1])
        come, gone = (dict(d.rows(f"SELECT item, SUM(quantity) FROM {s} GROUP BY item")[1]) for s in ("received", "sent"))
        off = [(i, (come.get(i) or 0) - (gone.get(i) or 0), have[i]) for i in items if abs((come.get(i) or 0) - (gone.get(i) or 0) - have[i]) > .01]
        if off:
            doubt.append(t(f"**Received minus given is not the stock** for {len(off)} item{'s' * (len(off) != 1)}: ", f"**आया घटा दिया, स्टॉक के बराबर नहीं** ({len(off)} सामान): ") + ", ".join(t(f"{i} ({f(x)} by the entries, {f(y)} in stock)", f"{name('item', i)} (एंट्री से {f(x)}, स्टॉक में {f(y)})") for i, x, y in off[:5]) + t(". A stock count with a correction explains this.", "। स्टॉक की गिनती से किया गया सुधार इसका कारण हो सकता है।"))
        good = len(items) - len(off)
    if d.has("moves") and items and not me.info.get("own"):
        low = []
        for i in items:
            sum_, worst, since, n = 0, 0, None, 0
            for x, q in d.rows("SELECT date, SUM(quantity) FROM moves WHERE item = ? GROUP BY date ORDER BY date", [i])[1]:
                sum_ += q
                if sum_ < -.01 and (not p.times or any((z["from"] or "") <= x <= (z["to"] or "9999") for z in p.times)):
                    n += 1
                    since = since or x
                    worst = min(worst, sum_)
            if n:
                low.append((i, since, worst))
        if low:
            wrong.append(t(f"**More given than there was in stock**, for {len(low)} item{'s' * (len(low) != 1)}. Goods received were entered too late, with a wrong date, or not at all:", f"**स्टॉक से ज्यादा दिया गया**, {len(low)} सामान में। आया सामान देर से, गलत तारीख से, या भरा ही नहीं गया:"))
            for i, s, x in sorted(low, key=lambda r: r[2])[:8]:
                spot = [r for (side, on, item, _), rs in found.items() if side == "sent" and on == s and item == i for r in rs]
                wrong.append(t(f"- {i}: short by {f(-x)}, first on {day(s)}", f"- {name('item', i)}: {f(-x)} कम पड़ा, पहली बार {day(s)}") + (t(f". In the sheet: {sheet.at(me, spot)}", f"। शीट में: {sheet.at(me, spot)}") if spot else ""))
            for i, s, x in low:
                r = d.rows("SELECT date, vr, place, item, quantity, id FROM sent WHERE item = ? AND date <= ? ORDER BY date DESC, id DESC LIMIT 1", [i, s])[1]
                r and row(t("Stock below zero", "स्टॉक शून्य से नीचे"), "sent", (*r[0], t(f"short by {f(-x)}", f"{f(-x)} कम")))
    for s in ("sent", "received"):
        late = d.rows(f"SELECT date, vr, place, item, quantity, id FROM {s} WHERE date > ?", [d.today])[1] if not p.where and not p.times else []
        if late:
            wrong.append(t(f"**Date in the future**: {len(late)} line{'s' * (len(late) != 1)}.", f"**आगे की तारीख**: {len(late)} लाइनें।"))
            for r in late[:50]:
                row(t("Date in the future", "आगे की तारीख"), s, (*r, ""))
    twice = d.rows(f"SELECT gate_pass, COUNT(DISTINCT id), MIN(date), MIN(vr), MIN(place), MIN(item), SUM(quantity), MIN(id) FROM sent{and_} gate_pass IS NOT NULL GROUP BY gate_pass HAVING COUNT(DISTINCT id) > 1", a)[1]
    if twice:
        wrong.append(t("**Gate pass number used twice**: ", "**गेट पास नंबर दो बार**: ") + ", ".join(str(r[0]) for r in twice[:8]) + ".")
        for r in twice[:50]:
            row(t("Gate pass number used twice", "गेट पास नंबर दो बार"), "sent", (r[2], r[3], r[4], r[5], r[6], r[7], t(f"gate pass {r[0]}", f"गेट पास {r[0]}")))

    # ---------- what is worth a look ----------
    # Two gate passes are the same only when every item and quantity is, and the sheet has no two paper gate passes for them.
    # One or two pieces for single people look alike without being the same.
    entry, head = {}, {}
    for id_, on, vr, place, who, i, q in d.rows(f"SELECT id, date, vr, place, COALESCE(person, ''), item, quantity FROM sent{w} ORDER BY id", a)[1]:
        entry.setdefault(id_, []).append((i, q))
        head.setdefault(id_, (on, place, who, vr))
    twins = {}
    for id_, xs in entry.items():
        on, place, who, _ = head[id_]
        if sum(q for _, q in xs) >= 10:
            twins.setdefault((on, place, who, tuple(sorted(xs))), []).append(id_)
    paper = {tuple(r) for r in d.rows("SELECT date, item, quantity FROM sheet_rows WHERE gate_pass IS NOT NULL")[1]} if d.has("sheet_rows") else set()
    same = sorted(((k, v) for k, v in twins.items() if len(v) > 1 and not all((k[0], i, q) in paper for i, q in k[3])), key=lambda x: x[0][0], reverse=True)
    if same:
        doubt.append(t(f"**Perhaps entered twice**: {len(same)} time{'s' * (len(same) != 1)} there are gate passes with the same date, place, items and quantities. They can also be two real deliveries. The newest:", f"**शायद दो बार भरा गया**: {len(same)} बार एक जैसे गेट पास हैं: वही तारीख, जगह, सामान और संख्या। ये दो असली डिलीवरी भी हो सकती हैं। सबसे नए:"))
        for n, ((on, place, who, xs), idx) in enumerate(same):
            vrs = ", ".join(str(head[x][3]) for x in idx)
            if n < 4:
                spot = found.get(("sent", on, *xs[0]))
                doubt.append(f"- {day(on)}, {name('place', place)}: " + ", ".join(f"{name('item', i)} {f(q)}" for i, q in xs[:5]) + t(f", {len(idx)} times ({vrs})", f", {len(idx)} बार ({vrs})") + (t(f". In the sheet: {sheet.at(me, spot)}", f"। शीट में: {sheet.at(me, spot)}") if spot else ""))
            for i, q in xs:
                row(t("Perhaps entered twice", "शायद दो बार भरा"), "sent", (on, vrs, place, i, q, idx[-1], t(f"{len(idx)} times", f"{len(idx)} बार")))
    odd = unusual(d, w, a)
    if odd:
        doubt.append(t(f"**Unusually large quantity**: {len(odd)} line{'s' * (len(odd) != 1)}, for example {name('item', odd[0][1][0])} {f(odd[0][1][1])} on {day(odd[0][1][2])} (usual: {f(odd[0][2])}).", f"**संख्या आम से बहुत ज्यादा**: {len(odd)} लाइनें, जैसे {name('item', odd[0][1][0])} {f(odd[0][1][1])}, {day(odd[0][1][2])} (आम तौर पर {f(odd[0][2])})।"))
        for _, r, m in odd:
            row(t("Unusually large", "आम से बहुत ज्यादा"), "sent", (r[2], r[3], name("place", r[4]), r[0], r[1], r[5], t(f"usual: {f(m)}", f"आम तौर पर {f(m)}")))

    # ---------- what is missing ----------
    n, place, person, price = (x or 0 for x in d.rows(f"SELECT COUNT(*), SUM(place = 'Not recorded' OR place IS NULL), SUM(person IS NULL), SUM(value IS NULL) FROM sent{w}", a)[1][0])
    gaps = [(place, t("no place", "जगह नहीं")), (person, t("no person", "व्यक्ति नहीं"))] + ([(price, t("no price", "कीमत नहीं"))] if me.info.get("values") else [])
    miss = [t(f"Goods given: of {f(n)} lines ", f"दिया सामान: {f(n)} लाइनों में से ") + ", ".join(t(f"{f(x)} have {y}", f"{f(x)} में {y}") for x, y in gaps if x) + t(".", "।")] if any(x for x, _ in gaps) else []
    if set(p.where) <= set(goods):
        rw, ra = me.where(type(p)(**{**p.state(), "side": "received", "extra": {"what": "purchase"}}))
        m, party = (x or 0 for x in d.rows(f"SELECT COUNT(*), SUM(supplier IS NULL) FROM received{rw}", ra)[1][0])
        if party:
            miss.append(t(f"Goods received: {f(party)} of {f(m)} lines have no party. That is allowed.", f"आया सामान: {f(m)} में से {f(party)} लाइनों में पार्टी नहीं है। ऐसा करने की अनुमति है।"))
    if d.has("drafts") and not p.where and not p.times and (x := d.one("SELECT COUNT(DISTINCT id) FROM drafts")):
        miss.append(t(f"Unfinished entries (drafts): {f(x)}. They do not count yet.", f"अधूरी एंट्रियां (ड्राफ्ट): {f(x)}। ये अभी गिनी नहीं जातीं।"))

    # ---------- the answer ----------
    kinds = list(dict.fromkeys(r[0] for r in rows))
    me.out["value"] = [[k, sum(1 for r in rows if r[0] == k)] for k in kinds]
    lines = []
    if wrong:
        lines.append(t("**Yes, there are mismatches in the data.**", "**हां, डाटा में गड़बड़ी है।**"))
    elif doubt:
        lines.append(t("**I found no clear mismatch, but some entries are worth a look.**", "**साफ गड़बड़ी नहीं मिली, पर कुछ एंट्रियां देख लेने लायक हैं।**"))
    else:
        lines.append(t("**No, I found no mismatch.**", "**नहीं, कोई गड़बड़ी नहीं मिली।**"))
    lines += wrong + doubt
    if miss:
        lines += [t("**Not filled in**", "**जो भरा नहीं है**")] + ["- " + x for x in miss]
    if whole and items and good:
        lines.append(t(f"What fits: for {good} of {len(items)} items, received minus given is exactly the stock.", f"जो सही है: {len(items)} में से {good} सामान में आया घटा दिया, ठीक स्टॉक के बराबर है।"))
    lines.append(t("I can only compare the entries with each other. Whether they match the goods in the store, only a stock count can show.", "मैं सिर्फ एंट्रियों को आपस में मिला सकता हूँ। वे स्टोर के असली सामान से मिलती हैं या नहीं, यह सिर्फ स्टॉक की गिनती से पता चलेगा।"))
    if me.d.has("sheet_rows"):
        lines.append(t("You can ask next: \"where is the issue in the imported sheet\"", "आगे पूछ सकते हैं: \"इंपोर्ट की गई शीट में गड़बड़ी कहां है\""))
    if p.where or p.times:
        lines.append(me.head(p) + ".")
    if rows:
        me.table(t("Entries to look at", "देखने लायक एंट्रियां"), [(t("What", "क्या"), "text"), (t("Date", "तारीख"), "text"), (t("VR no.", "वीआर नंबर"), "text"), (WORD["place"][me.hi], "text"), (WORD["item"][me.hi], "text"), (t("Quantity", "संख्या"), "qty"), (t("Note", "नोट"), "text")], rows)
        me.out["table"]["ids"] = ids
    me.link("help", key="count")
    return me.say(*lines)


def unusual(d, w: str, a: list) -> list:
    """Lines far above what is usual for the same item, by the median, which a few big ones cannot move."""
    by, odd = {}, []
    for r in d.rows(f"SELECT item, quantity, date, vr, place, id FROM sent{w}", a)[1]:
        by.setdefault(r[0], []).append(r)
    for rs in by.values():
        if len(rs) < 12:
            continue
        m = st.median(r[1] for r in rs)
        mad = st.median(abs(r[1] - m) for r in rs) or max(1, m * .25)
        odd += [(r[1] / max(1, m), r, m) for r in rs if .6745 * (r[1] - m) / mad > 8 and r[1] >= 5 * max(1, m)]
    return sorted(odd, key=lambda o: o[1][2], reverse=True)


class _Count:
    measure, side = "quantity", "sent"
