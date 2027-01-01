"""Shows a problem where it is in the imported Excel file: tab and row."""
import re

# Words for the file the entries came from
SHEET = r"\bsheets?\b|\bexcel\b|\bexel\b|\bworkbook\b|\bimport\w*|\bfiles?\b|\btabs?\b|\brows?\b|\bsummary tab\b|शीट|एक्सेल|इंपोर्ट|इम्पोर्ट|फाइल|फ़ाइल|टैब"
WHERE = r"\bwhere\b|\bwhich (?:row|line|tab|sheet|entry|entries|one|ones)\b|\bkaha+n?\b|\bkis (?:row|line|tab|sheet)\b|\bkaun ?s[aie] (?:row|line|entry)\b|\blocation\b|कहां|कहाँ|किस (?:लाइन|टैब|शीट)|कौन सी (?:लाइन|एंट्री)"


def asked(low: str) -> bool:
    return bool(re.search(SHEET, low))


def places(d) -> dict:
    """(side, date, item, quantity) -> the rows of the file with it, in their order"""
    out = {}
    if d.has("sheet_rows"):
        for tab, row, *key in d.rows("SELECT tab, row_no, side, date, item, quantity FROM sheet_rows WHERE used = 1")[1]:
            out.setdefault(tuple(key), []).append((tab.strip(), row))
    return out


def at(me, rows: list) -> str:
    """"tab plain clothes, row 27" or "tab plain clothes, rows 27 and 31"."""
    tabs = {}
    for tab, row in rows:
        tabs.setdefault(tab, []).append(row)
    say = lambda r: ", ".join(map(str, sorted(set(r))[:6]))
    return "; ".join(me.t(f"tab \"{t}\", row{'s' * (len(set(r)) > 1)} {say(r)}", f"टैब \"{t}\", लाइन {say(r)}") for t, r in tabs.items())


def short(d, items: list, times: list = ()) -> list:
    """Days on which, by the file alone, more had gone out than had come in: (item, date, balance, rows of the day, next row with goods)."""
    out = []
    for i in items:
        rows = d.rows("SELECT date, side, quantity, tab, row_no FROM sheet_rows WHERE item = ? AND used = 1 AND date IS NOT NULL ORDER BY date", [i])[1]
        if not any(r[1] == "received" for r in rows):
            continue
        sum_ = 0
        for day in sorted({r[0] for r in rows}):
            sum_ += sum(r[2] if r[1] == "received" else -r[2] for r in rows if r[0] == day)
            if sum_ < -.01 and (not times or any((t["from"] or "") <= day <= (t["to"] or "9999") for t in times)):
                out.append((i, day, sum_, [(r[3].strip(), r[4]) for r in rows if r[0] == day and r[1] == "sent"], next(((r[0], r[2], r[3].strip(), r[4]) for r in rows if r[0] > day and r[1] == "received"), None)))
    return out


def run(me, p) -> dict:
    d, t, day, name = me.d, me.t, me.day, me.name
    f = lambda n: me.f(n, _Count(), False)
    w, a = me.where(p, table="sheet_rows")
    and_ = f"{w}{' AND' if w else ' WHERE'}"
    files = d.list("SELECT DISTINCT file FROM sheet_rows")
    tracked = d.list("SELECT item FROM stock") if d.has("stock") else []
    seen = set(d.list(f"SELECT DISTINCT item FROM sheet_rows{w}", a))
    lines, rows = [], []
    put = lambda what, tab, row, date, item, q, note: rows.append((tab.strip() if tab else "", row, what, day(date) if date else "", name("item", item), q, note))

    # ---------- more given than received ----------
    low = short(d, [i for i in tracked if i in seen], p.times)
    if low:
        by = {}
        for x in low:
            by.setdefault(x[0], []).append(x)
        lines.append(t(f"**1. More given than received** ({len(by)} item{'s' * (len(by) != 1)}). On these days the sheet gives out more than had come in until then:", f"**1. आने से ज्यादा दिया** ({len(by)} सामान)। इन दिनों शीट में उससे ज्यादा दिया गया जितना तब तक आया था:"))
        for i, xs in sorted(by.items(), key=lambda kv: min(x[2] for x in kv[1])):
            _, on, n, where, later = min(xs, key=lambda x: x[2])
            s = t(f"- **{i}**: {at(me, where)}, {day(on)}, short by {f(-n)}.", f"- **{name('item', i)}**: {at(me, where)}, {day(on)}, {f(-n)} कम।")
            if later:
                s += t(f" The next {f(later[1])} came on {day(later[0])} (row {later[3]}).", f" अगला {f(later[1])} {day(later[0])} को आया (लाइन {later[3]})।")
            lines.append(s + (t(f" Also on {len(xs) - 1} other day{'s' * (len(xs) != 2)}.", f" {len(xs) - 1} और दिन भी।") if len(xs) > 1 else ""))
            for _, on, n, where, later in xs:
                for tab, row in where:
                    put(t("More given than received", "आने से ज्यादा दिया"), tab, row, on, i, -n, t(f"short by {f(-n)}", f"{f(-n)} कम"))

    # ---------- SUMMARY against the other tabs ----------
    if d.has("sheet_summary") and set(p.where) <= {"item"}:
        cond = f" AND item IN ({', '.join('?' * len(p.where['item']))})" if p.where.get("item") else ""
        got = d.rows(f"SELECT item, fy, quantity, tabs, row_no FROM sheet_summary WHERE ABS(quantity - tabs) > .01{cond}", p.where.get("item", []))[1]
        fys = {x["label"] for x in p.times if x["size"] == "year"}
        got = [r for r in got if not p.times or r[1] in fys]
        if got:
            by = {}
            for r in got:
                by.setdefault((r[0], r[4]), []).append(r)
            whole = {i: d.rows("SELECT SUM(quantity), SUM(tabs) FROM sheet_summary WHERE item = ?", [i])[1][0] for i, _ in by}
            lines.append(t(f"**2. The tab SUMMARY does not agree with the other tabs** ({len(by)} item{'s' * (len(by) != 1)}):", f"**2. SUMMARY टैब बाकी टैब से नहीं मिलता** ({len(by)} सामान):"))
            order = sorted(by.items(), key=lambda kv: kv[0][1])
            for (i, row), rs in order:
                x, y = whole[i]
                why = ""
                if abs(x - y) < .01:
                    why = t(" In all it is the same, so only the years differ.", " कुल जोड़ बराबर है, सिर्फ साल अलग हैं।")
                elif y and abs(x - 2 * y) < .01:
                    why = t(" SUMMARY has exactly double: the repeated rows were counted twice.", " SUMMARY में ठीक दोगुना है: दोहराई गई लाइनें दो बार गिनी गईं।")
                lines.append(t(f"- **{i}** (row {row}): ", f"- **{name('item', i)}** (लाइन {row}): ") + "; ".join(t(f"{r[1]} SUMMARY {f(r[2])}, tabs {f(r[3])}", f"{r[1]} में SUMMARY {f(r[2])}, टैब {f(r[3])}") for r in rs) + "." * (not me.hi) + "।" * me.hi + why)
                for r in rs:
                    put(t("SUMMARY does not agree", "SUMMARY नहीं मिलता"), "SUMMARY", row, None, i, r[2], t(f"{r[1]}: the other tabs give {f(r[3])}", f"{r[1]}: बाकी टैब में {f(r[3])}"))

    # ---------- rows that could not be read for certain ----------
    doubt = d.rows(f"SELECT tab, row_no, date, item, quantity, note, used FROM sheet_rows{and_} level IN ('check', 'error') ORDER BY used, tab, row_no", a)[1]
    left = [r for r in doubt if not r[6]]
    told = [r for r in doubt if r[6]]
    if told:
        lines.append(t(f"**3. Rows to check** ({len({(r[0], r[1]) for r in told})}): the date or quantity in the sheet was not clear.", f"**3. जांचने वाली लाइनें** ({len({(r[0], r[1]) for r in told})}): शीट में तारीख या संख्या साफ नहीं थी।"))
        notes = {}
        for r in told:
            notes.setdefault(r[5], []).append((r[0], r[1], r[2]))
        for n, rs in list(notes.items())[:8]:
            lines.append(f"- {at(me, [(x[0].strip(), x[1]) for x in rs])}: {n}" + (t(f" Entered as {day(rs[0][2])}.", f" {day(rs[0][2])} भरी गई।") if len(rs) == 1 and rs[0][2] else ""))
        len(notes) > 8 and lines.append(t("The rest is in the table.", "बाकी तालिका में है।"))
        for r in told:
            put(t("Please check", "जांचें"), r[0], r[1], r[2], r[3], r[4], r[5])
    if left:
        lines.append(t("**4. Rows not taken over**: ", "**4. जो लाइनें नहीं ली गईं**: ") + at(me, [(r[0].strip(), r[1]) for r in left]) + ". " + " ".join(dict.fromkeys(r[5] for r in left)))
        for r in left:
            put(t("Not taken over", "नहीं ली गई"), r[0], r[1], r[2], r[3], r[4], r[5])
    # Two rows are the same only when every quantity in them is, and no paper gate pass tells them apart
    full = {}
    for tab, row, on, place, i, q in d.rows(f"SELECT tab, row_no, date, place, item, quantity FROM sheet_rows{and_} used = 1 AND side = 'sent' AND gate_pass IS NULL ORDER BY tab, row_no", a)[1]:
        full.setdefault((tab.strip(), row, on, place), []).append((i, q))
    twins = {}
    for (tab, row, on, place), xs in full.items():
        if sum(q for _, q in xs) >= 10:
            twins.setdefault((tab, on, place, tuple(sorted(xs))), []).append(row)
    twins = {k: v for k, v in twins.items() if len(v) > 1}
    if twins:
        lines.append(t(f"**5. Perhaps written twice** ({len(twins)}): two rows with the same date, place and quantities. They can also be two real deliveries.", f"**5. शायद दो बार लिखा** ({len(twins)}): दो लाइनों में वही तारीख, जगह और संख्या। ये दो असली डिलीवरी भी हो सकती हैं।"))
        for n, ((tab, on, place, xs), rs) in enumerate(twins.items()):
            if n < 6:
                lines.append(f"- {at(me, [(tab, r) for r in rs])}, {day(on)}: " + ", ".join(f"{name('item', i)} {f(q)}" for i, q in xs))
            for i, q in xs:
                for r in rs:
                    put(t("Perhaps written twice", "शायद दो बार लिखा"), tab, r, on, i, q, "")
    fixed = d.one(f"SELECT COUNT(DISTINCT tab || row_no || side) FROM sheet_rows{and_} level = 'fixed'", a) or 0

    me.out["value"] = [[k, sum(1 for r in rows if r[2] == k)] for k in dict.fromkeys(r[2] for r in rows)]
    head = ", ".join(f"\"{x}\"" for x in files[:3])
    # Only what was found gets a number, without gaps
    n = 0
    for k, s in enumerate(lines):
        if re.match(r"\*\*\d\. ", s):
            n += 1
            lines[k] = re.sub(r"^\*\*\d", f"**{n}", s)
    first = t(f"I looked through the imported file {head}. This needs a look:", f"मैंने इंपोर्ट की गई फाइल {head} देखी। इन पर ध्यान दें:") if lines else t(f"I found no problem in the imported file {head}.", f"इंपोर्ट की गई फाइल {head} में कोई गड़बड़ी नहीं मिली।")
    if fixed:
        lines.append(t(f"Corrected by itself when it was read: {fixed} rows, mostly day and month in the wrong order.", f"पढ़ते समय अपने आप ठीक हुईं: {fixed} लाइनें, ज्यादातर दिन और महीना उल्टा लिखा था।"))
    lines.append(t("Correct it in Sevarth, not in the sheet: a change in the old file does not come into the register.", "सुधार सेवार्थ में करें, शीट में नहीं: पुरानी फाइल का बदलाव रजिस्टर में नहीं आता।"))
    if p.where or p.times:
        lines.append(", ".join(filter(None, [me.of(p.where), me.period(p.times) if p.times else ""])) + ".")
    if rows:
        rows.sort(key=lambda r: (r[0] == "SUMMARY", r[0], r[1]))
        me.table(t("Where in the sheet", "शीट में कहां"), [(t("Tab", "टैब"), "text"), (t("Row", "लाइन"), "qty"), (t("What", "क्या"), "text"), (t("Date", "तारीख"), "text"), (t("Item", "सामान"), "text"), (t("Quantity", "संख्या"), "qty"), (t("Note", "नोट"), "text")], rows)
    me.link("help", key="mistakes")
    return me.say(first, *lines)


class _Count:
    measure, side = "quantity", "sent"
