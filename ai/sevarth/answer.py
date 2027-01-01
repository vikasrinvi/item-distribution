"""Works a plan out in exact SQL and says the result in English or Hindi."""
import re
from datetime import date

from . import suggest, talk, topics, when
from .names import Names
from .words import fold, tokens

MONTHS = {"en": "January February March April May June July August September October November December".split(),
          "hi": "जनवरी फरवरी मार्च अप्रैल मई जून जुलाई अगस्त सितंबर अक्टूबर नवंबर दिसंबर".split()}
WORD = {"place": ("Place", "जगह"), "item": ("Item", "सामान"), "category": ("Category", "श्रेणी"), "department": ("Department", "विभाग"), "supplier": ("Party", "पार्टी"), "person": ("Person", "व्यक्ति"), "vehicle": ("Vehicle", "वाहन"),
        "driver": ("Driver", "ड्राइवर"), "user": ("Entered by", "किसने भरा"), "district": ("District", "जिला"), "month": ("Month", "महीना"), "year": ("Financial year", "वित्तीय वर्ष"), "day": ("Date", "तारीख"), "quarter": ("Quarter", "तिमाही"), "week": ("Week from", "सप्ताह")}
MANY = {"place": ("places", "जगहें"), "item": ("items", "सामान"), "category": ("categories", "श्रेणियां"), "department": ("departments", "विभाग"), "supplier": ("parties", "पार्टियां"), "person": ("people", "लोग"), "vehicle": ("vehicles", "वाहन"), "driver": ("drivers", "ड्राइवर"),
        "user": ("people", "लोग"), "district": ("districts", "जिले"), "month": ("months", "महीने"), "year": ("financial years", "वित्तीय वर्ष"), "day": ("days", "दिन"), "quarter": ("quarters", "तिमाहियां"), "week": ("weeks", "सप्ताह")}
COLUMN = {"year": "fy", "day": "date", "user": "entered_by", "quarter": "fy || ' Q' || ((CAST(substr(date,6,2) AS INTEGER) + 8) % 12 / 3 + 1)", "week": "date(date, '-6 days', 'weekday 1')"}
UNKNOWN = {"Not recorded"}


def money(n) -> str:
    n = round(n)
    s, sign = str(abs(n)), "-" if n < 0 else ""
    if len(s) > 3:
        s = re.sub(r"(?<=\d)(?=(\d\d)+$)", ",", s[:-3]) + "," + s[-3:]
    return sign + s


def num(n) -> str:
    n = round(float(n or 0), 2)
    return money(n) if n == int(n) else money(int(n)) + ("%.2f" % abs(n - int(n)))[1:].rstrip("0")


class Answer:
    def __init__(self, data, mind, lang="en", model=False):
        self.d, self.mind, self.hi = data, mind, lang == "hi"
        self.lang, self.model = lang, model
        self.info = dict(data.rows("SELECT key, value FROM info")[1])
        self.show = mind.names.show
        self.out = {}

    def t(self, en: str, hi: str) -> str:
        return hi if self.hi else en

    def name(self, kind: str, n) -> str:
        if n is None or n == "":
            return self.t("Not recorded", "दर्ज नहीं")
        if kind == "month":
            return f"{MONTHS[self.lang][int(n[5:7]) - 1]} {n[:4]}"
        if kind in ("day", "week"):
            return self.day(n)
        return self.show.get((kind, n), n) if self.hi else str(n)

    @staticmethod
    def day(d) -> str:
        return "-".join(reversed(d[:10].split("-"))) if d else ""

    def period(self, times) -> str:
        said = []
        for p in times:
            if p["size"] == "month":
                said.append(self.name("month", p["label"]))
            elif p.get("label"):
                said.append(p["label"])
            elif p["from"] and p["from"] == p["to"]:
                said.append(self.day(p["from"]))
            elif not p["from"]:
                said.append(self.t(f"up to {self.day(p['to'])}", f"{self.day(p['to'])} तक"))
            else:
                said.append(self.t(f"{self.day(p['from'])} to {self.day(p['to'])}", f"{self.day(p['from'])} से {self.day(p['to'])} तक"))
        return ", ".join(said) or self.t("all dates", "सभी तारीखें")

    def of(self, where) -> str:
        said = []
        for k, v in where.items():
            if k == "place_type":
                said.append(self.t("temples", "मंदिर"))
            elif k == "category" and len(v) > 1 and all("clothes" in x.lower() for x in v):
                said.append(" + ".join(self.name(k, x) for x in v))
            else:
                said.append(self.t(" and ", " और ").join(self.name(k, x) for x in v) if len(v) < 5 else self.t(f"{len(v)} {MANY[k][0]}", f"{len(v)} {MANY[k][1]}"))
        return ", ".join(said)

    # ---------- SQL ----------

    def where(self, p, times=None, skip=(), table=None):
        table = table or p.side
        cond, args = [], []
        for k, names in p.where.items():
            if k in skip:
                continue
            q = ", ".join("?" * len(names))
            if k == "person" and table == "sent":
                cond.append(f"(requested_by IN ({q}) OR received_by IN ({q}))")
                args += names * 2
            else:
                col = {"user": "entered_by"}.get(k, k)
                if table in self.d.columns and col not in self.d.columns[table]:
                    continue
                cond.append(f"{col} IN ({q})")
                args += names
        ts = p.times if times is None else times
        if ts:
            alt = []
            for t in ts:
                a = []
                if t["from"]:
                    a.append("date >= ?")
                    args.append(t["from"])
                if t["to"]:
                    a.append("date <= ?")
                    args.append(t["to"])
                alt.append("(" + " AND ".join(a) + ")")
            cond.append("(" + " OR ".join(alt) + ")")
        if table == "received":
            cond.append("kind = '%s'" % {"return": "return", "opening": "opening"}.get(p.extra.get("what"), "purchase"))
        if p.extra.get("direct") and table == "sent":
            cond.append("direct = 1")
        return (" WHERE " + " AND ".join(cond) if cond else ""), args

    def figure(self, p):
        """(SQL, words, is money)"""
        if p.measure == "value" and p.side == "sent":
            return "SUM(value)", self.t("Donation value", "दान का मूल्य"), True
        if p.measure == "passes":
            return "COUNT(DISTINCT id)", self.t("Gate passes", "गेट पास") if p.side == "sent" else self.t("Entries", "एंट्रियां"), False
        if p.side == "received":
            return "SUM(quantity)", {"return": self.t("Quantity returned", "वापस आई संख्या"), "opening": self.t("Opening stock", "शुरुआती स्टॉक")}.get(p.extra.get("what"), self.t("Quantity received", "आई संख्या")), False
        return "SUM(quantity)", self.t("Quantity sent", "भेजी गई संख्या"), False

    def f(self, n, p, unit=True) -> str:
        if n is None:
            n = 0
        if p.measure == "value" and p.side == "sent":
            return self.t("Rs. ", "रु. ") + money(n)
        if p.measure == "passes":
            return num(n) + (" " + self.t("gate passes", "गेट पास") if unit and p.side == "sent" else " " + self.t("entries", "एंट्रियां") if unit else "")
        return num(n) + (" " + (self.unit(p) if n != 1 or self.hi else self.unit(p).replace("pieces", "piece")) if unit else "")

    def unit(self, p) -> str:
        w, a = self.where(p)
        u = self.d.list(f"SELECT DISTINCT unit FROM {p.side}{w} LIMIT 3", a) if self.d.has(p.side) else ["piece"]
        return self.t("sq ft", "वर्ग फुट") if u == ["sqft"] else self.t("pieces", "नग")

    def many(self, n, group):
        """"1 place", "3 places"."""
        return f"{num(n)} {WORD[group][0].lower() if n == 1 and group != 'user' and not self.hi else MANY[group][self.hi]}"

    def docs(self, n, p):
        return f"{num(n)} " + (self.t("gate pass" if n == 1 else "gate passes", "गेट पास") if p.side == "sent" else self.t("entry" if n == 1 else "entries", "एंट्रियां"))

    def verb(self, p) -> str:
        if p.side == "received":
            return {"return": self.t("came back", "वापस आया"), "opening": self.t("was opening stock", "शुरुआती स्टॉक था")}.get(p.extra.get("what"), self.t("came in", "आया"))
        return self.t("was given", "दिया गया")

    def head(self, p, times=None) -> str:
        of = self.of(p.where)
        side = self.t("Goods given", "दिया गया सामान") if p.side == "sent" else {"return": self.t("Goods returned", "वापस आया सामान"), "opening": self.t("Opening stock", "शुरुआती स्टॉक")}.get(p.extra.get("what"), self.t("Goods received", "आया हुआ सामान"))
        return ", ".join(filter(None, [side + (self.t(" (direct)", " (सीधा)") if p.extra.get("direct") else ""), of, self.period(p.times if times is None else times)]))

    # ---------- putting an answer together ----------

    def table(self, title, cols, rows, total=None):
        """cols: (label, type, kind of name)"""
        self.out["table"] = {"title": title, "columns": [[c[0], c[1]] for c in cols], "rows": [list(r) for r in rows[:200]], "more": max(0, len(rows) - 200), "total": total}

    def chart(self, kind, title, labels, series, is_money=False, time=False):
        if len(labels) > 1:
            self.out["chart"] = {"kind": kind, "title": title, "labels": labels, "series": series, "money": is_money, "time": time}

    def say(self, *lines):
        self.out["text"] = "\n".join(filter(None, lines))
        return self.out

    def link(self, what, **args):
        self.out.setdefault("links", []).append({"to": what, **args})

    def run(self, p) -> dict:
        self.out = {"kind": p.kind}
        if p.side not in self.d.columns or p.kind in ("together", "delivery", "unusual", "summary"):
            p.side = "sent"
        if p.side == "sent":
            p.extra.pop("what", None)
        if p.side == "received" and p.group in ("person", "vehicle", "driver", "district", "place_type"):
            p.group = "supplier"
        if p.split and p.split not in COLUMN and p.split not in self.d.columns[p.side]:
            p.split = None
        if p.measure == "value" and not self.info.get("values"):
            self.out["denied"] = True
            return self.say(self.t("You do not have the permission to see values in rupees.", "आपको रुपये में मूल्य देखने की अनुमति नहीं है।"))
        if p.kind in ("stock",) and not self.d.has("stock") or p.kind in ("outlook", "summary") and not self.info.get("reports"):
            self.out["denied"] = True
            return self.say(self.t("You do not have the permission to see this.", "आपको यह देखने की अनुमति नहीं है।"))
        out = getattr(self, "do_" + p.kind)(p)
        self.notes(p)
        return out

    def notes(self, p):
        more = []
        if p.guesses:
            more.append(self.t("I read ", "मैंने यह समझा: ") + ", ".join(self.t(f'"{a}" as {b}', f'"{a}" = {b}') for a, b in p.guesses) + ".")
        if p.measure == "value" and p.side == "received" and p.kind not in ("stock", "price"):
            more.append(self.t("The register has no purchase cost, only the donation price of what is given.", "रजिस्टर में खरीद की लागत नहीं है, सिर्फ दिए गए सामान का दान मूल्य है।"))
        if p.measure == "value" and p.side == "sent" and p.kind in ("total", "list", "rank", "trend", "compare", "share", "average", "change"):
            w, a = self.where(p)
            un = self.d.list(f"SELECT DISTINCT item FROM sent{w}{' AND' if w else ' WHERE'} value IS NULL", a)
            un and more.append(self.t("No price is set for some dates of: ", "इनकी कुछ तारीखों की कीमत नहीं है: ") + ", ".join(self.name("item", i) for i in un[:6]) + self.t(". They are missing in the value.", "। वे मूल्य में शामिल नहीं हैं।"))
        if self.info.get("own") and p.kind not in ("guide", "hello", "bot", "thanks", "stock", "price", "unknown", "write", "talk", "topic"):
            more.append(self.t("This counts only your own entries.", "इसमें सिर्फ आपकी अपनी एंट्रियां गिनी गई हैं।"))
        if p.unknown and p.kind not in ("unknown", "guide", "hello", "bot", "thanks", "write", "entry"):
            # First, because it says what the answer below is not about
            self.out["text"] = (self.t("I did not understand: ", "यह नहीं समझा: ") + ", ".join(f'"{w}"' for w in p.unknown[:5]) + self.t(". The answer does not take it into account.", "। जवाब में इसका ध्यान नहीं रखा गया है।")) + "\n" + self.out.get("text", "")
        if more:
            self.out["text"] = self.out.get("text", "") + "\n" + "\n".join(more)

    # ---------- totals, lists, rankings ----------

    def do_total(self, p):
        if p.group:
            return self.do_list(p)
        sql, label, cash = self.figure(p)
        w, a = self.where(p)
        n, docs, places, kinds, first, last = self.d.rows(f"SELECT {sql}, COUNT(DISTINCT id), COUNT(DISTINCT place), COUNT(DISTINCT item), MIN(date), MAX(date) FROM {p.side}{w}", a)[1][0]
        if not docs:
            return self.nothing(p)
        self.out["value"] = n
        lines = [f"**{self.f(n, p)}**", self.head(p) + "."]
        extra = []
        if p.measure != "passes":
            extra.append(self.docs(docs, p))
        if p.side == "sent" and "place" not in p.where:
            extra.append(self.many(places, "place"))
        if "item" not in p.where:
            extra.append(self.t(f"{kinds} kind{'s' * (kinds != 1)} of goods", f"{kinds} तरह का सामान"))
        if first != last:
            extra.append(self.t(f"from {self.day(first)} to {self.day(last)}", f"{self.day(first)} से {self.day(last)} तक"))
        if self.d.one(f"SELECT COUNT(DISTINCT unit) FROM {p.side}{w}", a) > 1 and p.measure == "quantity":
            lines.append(self.t("Tiles and granite are counted in square feet.", "टाइल्स और ग्रेनाइट वर्ग फुट में गिने गए हैं।"))
        extra and lines.append(self.t("In ", "") + ", ".join(extra) + ("." if not self.hi else "।"))
        if "place" not in p.where and p.side == "sent" and places > 1:
            self.breakdown(p, "place")
        elif "item" not in p.where and kinds > 1:
            self.breakdown(p, "item")
        else:
            self.breakdown(p, "year" if not p.times else "month")
        return self.say(*lines)

    def breakdown(self, p, group):
        sql, label, cash = self.figure(p)
        rows = self.grouped(p, group, "name" if group in ("year", "month") else "most")
        if len(rows) > 1:
            self.table(self.head(p), [(WORD[group][self.hi], "text"), (label, "money" if cash else "qty")], [(self.name(group, k), n) for k, n in rows], self._sum(p))

    def _sum(self, p):
        sql, *_ = self.figure(p)
        w, a = self.where(p)
        return self.d.one(f"SELECT {sql} FROM {p.side}{w}", a)

    def column(self, group):
        return COLUMN.get(group, group)

    def grouped(self, p, group, order="most", times=None, limit=None, than=None):
        sql, *_ = self.figure(p)
        w, a = self.where(p, times)
        col = self.column(group)
        if group not in COLUMN and group not in self.d.columns[p.side]:
            return []
        by = {"most": "2 DESC, 1", "least": "2, 1", "name": "1"}[order]
        have = f" HAVING {sql} {than[0]} {float(than[1])}" if than else f" HAVING {sql} IS NOT NULL"
        return self.d.rows(f"SELECT {col}, {sql} FROM {p.side}{w} GROUP BY 1{have} ORDER BY {by}" + (f" LIMIT {limit}" if limit else ""), a)[1]

    def do_list(self, p):
        g = p.group or "item"
        if g == "supplier" and p.side == "sent":
            p.side = "received"
        if g in when_groups():
            return self.do_trend(p)
        if p.split and p.split != g and not (p.split in p.where and len(p.where[p.split]) == 1):
            if all(x in COLUMN or x in self.d.columns[p.side] for x in (g, p.split)):
                return self.cross(p, g, p.split)
            p.split = None
        rows = self.grouped(p, g, limit=p.limit)
        if p.extra.get("both"):
            # Only those that have every one of the named things
            k = next((k for k, v in p.where.items() if len(v) > 1), None)
            for n in p.where.get(k, []):
                has = {r[0] for r in self.grouped(type(p)(**{**p.state(), "where": {**p.where, k: [n]}}), g)}
                rows = [r for r in rows if r[0] in has]
            p.limit = p.limit or len(rows)
        if not rows:
            return self.nothing(p) if not p.extra.get("both") else self.say(self.t(f"None has all of them: {self.head(p)}.", f"किसी में ये सभी नहीं हैं: {self.head(p)}।"))
        return self._ranked(p, g, rows)

    def do_flow(self, p):
        """What came in, what went out, and what is there now."""
        rows = []
        for side, what, en, hi in (("received", "opening", "Opening stock", "शुरुआती स्टॉक"), ("received", None, "Received", "आया"), ("received", "return", "Came back", "वापस आया"), ("sent", None, "Given", "दिया")):
            if side in self.d.columns:
                q = type(p)(**{**p.state(), "side": side, "measure": "quantity", "extra": {"what": what} if what else {}})
                rows.append((self.t(en, hi), self._sum(q) or 0, side, what))
        self.out["value"] = [[r[0], r[1]] for r in rows]
        if not any(r[1] for r in rows):
            return self.nothing(p)
        lines = [f"- {a}: **{num(n)}**" for a, n, _, what in rows if n or not what]
        if self.d.has("stock") and not p.times and set(p.where) <= {"item", "category", "department"}:
            w, a = self.where(p, [], table="stock")
            lines.append("- " + self.t("In stock now: ", "अभी स्टॉक में: ") + f"**{num(self.d.one(f'SELECT SUM(in_stock) FROM stock{w}', a) or 0)}**")
        self.table(self.of(p.where) or self.t("All goods", "सारा सामान"), [("", "text"), (self.t("Quantity", "संख्या"), "qty")], [(r[0], r[1]) for r in rows])
        return self.say(*lines, ", ".join(filter(None, [self.of(p.where), self.period(p.times)])) + ".")

    def _ranked(self, p, g, rows, least=False):
        sql, label, cash = self.figure(p)
        total = self._sum(p) or 0
        named = [r for r in rows if r[0] not in UNKNOWN and r[0]]
        many = MANY[g][self.hi]
        lines = []
        if not named and g not in when_groups():
            self.out["value"] = [[k, n] for k, n in rows]
            return self.say(self.t(f"The {WORD[g][0].lower()} is not recorded for these **{self.f(total, p)}**.", f"इन **{self.f(total, p)}** के लिए {WORD[g][1]} दर्ज नहीं है।"), self.head(p) + ".")
        if p.kind in ("list", "total") or p.than:
            lines.append(self.t(f"**{self.many(len(named) or len(rows), g)}**, {self.f(total if not p.limit and not p.than else sum(r[1] for r in rows), p)} in all.", f"**{len(named) or len(rows)} {many}**, कुल {self.f(total if not p.limit and not p.than else sum(r[1] for r in rows), p)}।"))
        top = named or rows
        if p.kind == "rank" and not p.than:
            k, n = top[0]
            share = f" ({100 * n / total:.0f}%)" if total and p.measure != "passes" and not least else ""
            word = self.t("The least" if least else "The most", "सबसे कम" if least else "सबसे ज्यादा")
            ties = [r for r in top[1:] if r[1] == n]
            lines.append(f"{word}: **{self.name(g, k)}**, {self.f(n, p)}{share}." + (self.t(f" {len(ties)} more have the same.", f" {len(ties)} और इतने ही हैं।") if ties else ""))
            if len(top) > 1 and not ties:
                lines.append(self.t("Then: ", "फिर: ") + ", ".join(f"{self.name(g, a)} ({self.f(b, p, False)})" for a, b in top[1:4]) + ".")
        else:
            lines += ["- " + self.name(g, k) + ": " + self.f(n, p, False) for k, n in rows[:6]]
            len(rows) > 6 and lines.append(self.t(f"and {len(rows) - 6} more in the table.", f"और {len(rows) - 6} तालिका में।"))
        lines.append(self.head(p) + ".")
        self.out["value"] = [[k, n] for k, n in rows]
        if len(rows) > 1:
            self.table(self.head(p), [(WORD[g][self.hi], "text"), (label, "money" if cash else "qty")], [(self.name(g, k), n) for k, n in rows], total if len(rows) > 1 and not p.limit and not p.than and p.measure != "passes" else None)
            self.chart("column" if g in when_groups() else "bar", label, [self.name(g, k) for k, _ in rows[:15]], {label: [n for _, n in rows[:15]]}, cash)
        return self.say(*lines)

    def do_rank(self, p):
        g = p.group or "place"
        if g == "supplier" and p.side == "sent":
            p.side = "received"
        # A single named thing cannot be ranked against itself
        if g in p.where and len(p.where[g]) == 1:
            g = "item" if g != "item" else "place"
        rows = self.grouped(p, g, p.order or "most", than=p.than)
        if g in ("place", "person") and not p.than:
            rows = [r for r in rows if r[0] not in UNKNOWN and r[0] is not None] or rows
        if not rows:
            return self.nothing(p) if not p.than else self.say(self.t(f"None. {self.head(p)}.", f"कोई नहीं। {self.head(p)}।"))
        if p.order == "least" and g in ("item", "place") and not p.than:
            p.extra["none"] = 1
        p.limit = p.limit or (None if p.than else 10)
        out = self._ranked(p, g, rows[:p.limit] if p.limit else rows, p.order == "least")
        return out

    def cross(self, p, g, s):
        """One row for each of g, one column for each of s."""
        sql, label, cash = self.figure(p)
        w, a = self.where(p)
        got = self.d.rows(f"SELECT {self.column(g)}, {self.column(s)}, {sql} FROM {p.side}{w} GROUP BY 1, 2", a)[1]
        if not got:
            return self.nothing(p)
        cell = {(x, y): n for x, y, n in got}
        size = {}
        for x, y, n in got:
            size[x] = size.get(x, 0) + (n or 0)
        cols = sorted({y for _, y, _ in got if y is not None}) if s in when_groups() else [k for k, _ in self.grouped(p, s)][:12]
        rows = sorted(size, key=lambda k: -size[k]) if g not in when_groups() else sorted(size)
        self.out["value"] = [[x, size[x]] for x in rows]
        self.table(self.head(p), [(WORD[g][self.hi], "text")] + [(self.name(s, c), "money" if cash else "qty") for c in cols] + [(self.t("Total", "कुल"), "money" if cash else "qty")], [[self.name(g, r)] + [cell.get((r, c)) for c in cols] + [size[r]] for r in rows])
        self.chart("stacked", label, [self.name(g, r) for r in rows[:12]], {self.name(s, c): [cell.get((r, c)) for r in rows[:12]] for c in cols[:7]}, cash)
        best = max(size, key=lambda k: size[k])
        if s in p.where and len(p.where[s]) > 1:
            # "Compare A and B by year": the sums of A and B are what is asked first
            sums = sorted(((sum(cell.get((r, c)) or 0 for r in rows), c) for c in p.where[s]), key=lambda x: -x[0])
            return self.say(*[f"- **{self.name(s, c)}**: {self.f(n, p)}" for n, c in sums], self.t(f"The most in {self.name(g, best)}: {self.f(size[best], p)} together.", f"सबसे ज्यादा {self.name(g, best)} में: कुल {self.f(size[best], p)}।"), self.head(p) + ".")
        return self.say(self.t(f"{label} for each {WORD[g][0].lower()} and {WORD[s][0].lower()}. In all **{self.f(sum(size.values()), p)}**; the most: {self.name(g, best)} with {self.f(size[best], p)}.",
                               f"{label}, हर {WORD[g][1]} और {WORD[s][1]} के लिए। कुल **{self.f(sum(size.values()), p)}**; सबसे ज्यादा {self.name(g, best)}: {self.f(size[best], p)}।"), self.head(p) + ".")

    def do_trend(self, p):
        g = p.group if p.group in when_groups() else "year"
        many = [k for k in ("item", "place", "category", "supplier") if 1 < len(p.where.get(k, [])) <= 7]
        if p.split and p.split not in when_groups() or many:
            p.group = g
            return self.cross(p, g, p.split if p.split and p.split not in when_groups() else many[0])
        sql, label, cash = self.figure(p)
        rows = self.grouped(p, g, "name")
        if not rows:
            return self.nothing(p)
        if len(rows) == 1 and g == "year" and p.times:
            again = self.grouped(p, "month", "name")
            if len(again) > 1:
                g, rows = "month", again
        self.out["value"] = [[k, n] for k, n in rows]
        self.table(self.head(p), [(WORD[g][self.hi], "text"), (label, "money" if cash else "qty")], [(self.name(g, k), n) for k, n in rows], self._sum(p) if p.measure != "passes" else None)
        show = rows[-36:]
        self.chart("column", label, [self.name(g, k) for k, _ in show], {label: [n for _, n in show]}, cash, True)
        top = max(rows, key=lambda r: r[1])
        low = min(rows, key=lambda r: r[1])
        lines = [self.t(f"In all **{self.f(self._sum(p), p)}** over {len(rows)} {MANY[g][0]}.", f"{len(rows)} {MANY[g][1]} में कुल **{self.f(self._sum(p), p)}**।")]
        if len(rows) > 1:
            lines.append(self.t(f"The most in {self.name(g, top[0])}: {self.f(top[1], p, False)}. The least in {self.name(g, low[0])}: {self.f(low[1], p, False)}.", f"सबसे ज्यादा {self.name(g, top[0])}: {self.f(top[1], p, False)}। सबसे कम {self.name(g, low[0])}: {self.f(low[1], p, False)}।"))
        if g == "year" and len(rows) > 2:
            a, b = rows[-3], rows[-2]
            if rows[-1][0] == when.fy_name(when.fy_of(date.fromisoformat(self.d.today))) and a[1]:
                lines.append(self.t(f"{b[0]} against {a[0]}: {self.pc(b[1], a[1])}. {rows[-1][0]} is still running.", f"{a[0]} के मुकाबले {b[0]}: {self.pc(b[1], a[1])}। {rows[-1][0]} अभी चल रहा है।"))
        return self.say(*lines, self.head(p) + ".")

    @staticmethod
    def pc(new, old) -> str:
        return "–" if not old else f"{100 * (new - old) / old:+.0f}%".replace("-", "−")

    def nothing(self, p):
        self.out["none"], self.out["value"] = True, 0
        lines = [self.t("**Nothing.** No entries for: ", "**कुछ नहीं।** इसकी कोई एंट्री नहीं है: ") + self.head(p) + "."]
        if p.times:
            sql, *_ = self.figure(p)
            w, a = self.where(p, [])
            n, first, last = self.d.rows(f"SELECT {sql}, MIN(date), MAX(date) FROM {p.side}{w}", a)[1][0]
            if n:
                lines.append(self.t(f"Over all dates it is {self.f(n, p)}, from {self.day(first)} to {self.day(last)}.", f"सभी तारीखों में {self.f(n, p)} है, {self.day(first)} से {self.day(last)} तक।"))
        elif p.side == "received" and "item" in p.where and p.extra.get("what") is None:
            w, a = self.where(p, table="opening")
            q = ", ".join("?" * len(p.where["item"]))
            n = self.d.one(f"SELECT SUM(quantity) FROM received WHERE kind = 'opening' AND item IN ({q})", p.where["item"])
            n and lines.append(self.t(f"But there was opening stock: {num(n)}.", f"पर शुरुआती स्टॉक था: {num(n)}।"))
        return self.say(*lines)

    def do_count(self, p):
        g = p.group
        moved = p.extra.get("moved")
        if g == "supplier":
            p.side = "received"
        if (moved or g in ("user",)) and (g in COLUMN or g in self.d.columns[p.side]):
            col = self.column(g)
            w, a = self.where(p)
            names = self.d.list(f"SELECT DISTINCT {col} FROM {p.side}{w}{' AND' if w else ' WHERE'} {col} IS NOT NULL ORDER BY 1", a)
            names = [n for n in names if n not in UNKNOWN]
            if not names:
                n = self._sum(p)
                self.out["value"] = 0
                return self.nothing(p) if not n else self.say(self.t(f"The {WORD[g][0].lower()} is not recorded for these {self.f(n, p)}.", f"इन {self.f(n, p)} के लिए {WORD[g][1]} दर्ज नहीं है।"), self.head(p) + ".")
            self.out["value"] = len(names)
            self.out["kind"] = "count"
            rows = [r for r in self.grouped(p, g) if r[0] in names]
            _, label, cash = self.figure(p)
            len(rows) > 1 and self.table(self.head(p), [(WORD[g][self.hi], "text"), (label, "money" if cash else "qty")], [(self.name(g, k), n) for k, n in rows])
            return self.say(f"**{self.many(len(names), g)}**" + (": " + ", ".join(self.name(g, n) for n in names) if len(names) <= 12 else "") + ".", self.head(p) + ".")
        names = self.d.rows("SELECT name, active FROM names WHERE kind = ?", [g])[1]
        on = [n for n, a in names if a and n not in UNKNOWN]
        self.out["value"] = len(on)
        len(on) > 12 and self.table(MANY[g][self.hi], [(WORD[g][self.hi], "text")], [[self.name(g, n)] for n in on])
        more = self.t(f" {len(names) - len(on)} more are not in use.", f" {len(names) - len(on)} और इस्तेमाल में नहीं हैं।") if len(names) - len(on) - sum(n in UNKNOWN for n, _ in names) > 0 else ""
        lines = [f"**{self.many(len(on), g)}**" + (": " + ", ".join(self.name(g, n) for n in on) if len(on) <= 12 else self.t(" in the list", " सूची में")) + "." + more]
        if g in ("place", "item"):
            n = len([x for x in self.d.list(f"SELECT DISTINCT {g} FROM sent") if x not in UNKNOWN])
            lines.append(self.t(f"{n} of them have {'got goods' if g == 'place' else 'been given'} so far.", f"इनमें से {n} {'को अब तक सामान मिला है' if g == 'place' else 'अब तक दिए गए हैं'}।"))
        return self.say(*lines)

    def do_missing(self, p):
        g = p.group if p.group in ("place", "item", "person", "category", "supplier") else ("place" if "item" in p.where or "category" in p.where else "item" if p.where else "place")
        if g in p.where and len(p.where[g]) == 1:
            one = p.where[g]
            q = type(p)(**{**p.state(), "kind": "total", "group": None})
            out = self.do_total(q)
            if out.get("none"):
                return out
            out["text"] = self.t(f"Yes, {self.name(g, one[0])} did: ", f"{self.name(g, one[0])} को मिला है: ") + out["text"]
            return out
        side = "received" if g == "supplier" else p.side if g in self.d.columns[p.side] else "sent"
        p.side = side
        w, a = self.where(p)
        got = set(self.d.list(f"SELECT DISTINCT {g} FROM {side}{w}", a))
        ever = dict(self.d.rows(f"SELECT {g}, MAX(date) FROM {side} GROUP BY 1")[1])
        # A place that never got anything in five years is rarely what is meant; both are shown, the lost ones first.
        names = [n for n, act in self.d.rows("SELECT name, active FROM names WHERE kind = ?", [g])[1] if act and n not in got and n not in UNKNOWN]
        lost = sorted([n for n in names if n in ever], key=lambda n: ever[n], reverse=True)
        never = [n for n in names if n not in ever]
        self.out["value"] = names
        if not names:
            return self.say(self.t(f"None: every one of the {MANY[g][0]} got something. {self.head(p)}.", f"कोई नहीं: सभी {MANY[g][1]} में कुछ न कुछ हुआ है। {self.head(p)}।"))
        self.table(self.head(p), [(WORD[g][self.hi], "text"), (self.t("Last time", "आखिरी बार"), "text")], [(self.name(g, n), self.day(ever[n]) if n in ever else self.t("never", "कभी नहीं")) for n in lost + never])
        lines = [self.t(f"**{self.many(len(names), g)}** without any entry: ", f"**{len(names)} {MANY[g][1]}** जिनकी कोई एंट्री नहीं: ") + ", ".join(self.name(g, n) for n in (lost + never)[:8]) + (" …" if len(names) > 8 else "") + "."]
        lost and never and lines.append(self.t(f"{len(lost)} of them had something earlier, {len(never)} never did.", f"इनमें से {len(lost)} में पहले कुछ हुआ था, {len(never)} में कभी नहीं।"))
        return self.say(*lines, self.head(p) + ".")

    # ---------- comparisons ----------

    def do_compare(self, p):
        many = [k for k, v in p.where.items() if len(v) > 1]
        if len(p.times) > 1:
            return self._periods(p, p.times[0], p.times[1]) if len(p.times) == 2 and not many else self._times(p)
        if not many:
            return self.do_change(p)
        g = p.group if p.group in many else many[0]
        if p.group in when_groups() or p.split in when_groups():
            return self.cross(p, p.group if p.group in when_groups() else p.split, g)
        sql, label, cash = self.figure(p)
        got = dict(self.grouped(p, g)) if g != "person" else {n: self._one(p, g, n) for n in p.where[g]}
        rows = sorted(((n, got.get(n) or 0) for n in p.where[g]), key=lambda r: -r[1])
        self.out["value"] = [[k, n] for k, n in rows]
        if not any(n for _, n in rows):
            return self.nothing(p)
        self.table(self.head(p), [(WORD[g][self.hi], "text"), (label, "money" if cash else "qty")], [(self.name(g, k), n) for k, n in rows])
        years = self.d.rows(f"SELECT fy, {g}, {sql} FROM {p.side}{self.where(p)[0]} GROUP BY 1, 2 ORDER BY 1", self.where(p)[1])[1]
        ys = sorted({y for y, _, _ in years})
        if len(ys) > 1:
            cell = {(y, k): n for y, k, n in years}
            self.chart("column", label, ys, {self.name(g, k): [cell.get((y, k)) for y in ys] for k, _ in rows}, cash, True)
        a, b = rows[0], rows[1]
        lines = [f"- **{self.name(g, k)}**: {self.f(n, p)}" for k, n in rows]
        if len(rows) == 2:
            lines.insert(0, self.t(f"{self.name(g, a[0])} is ahead by **{self.f(a[1] - b[1], p)}**" + (f" ({self.pc(a[1], b[1])})." if b[1] else "."), f"{self.name(g, a[0])} **{self.f(a[1] - b[1], p)}** से आगे है" + (f" ({self.pc(a[1], b[1])})।" if b[1] else "।")) if a[1] != b[1] else self.t("Both are the same.", "दोनों बराबर हैं।"))
        return self.say(*lines, self.head(p) + ".")

    def _one(self, p, g, n):
        q = type(p)(**{**p.state(), "where": {**p.where, g: [n]}})
        return self._sum(q)

    def _times(self, p):
        rows = []
        _, label, cash = self.figure(p)
        for t in p.times:
            q = type(p)(**{**p.state(), "times": [t]})
            rows.append((self.period([t]), self._sum(q) or 0))
        self.out["value"] = rows
        self.table(self.head(p), [(self.t("Period", "अवधि"), "text"), (label, "money" if cash else "qty")], rows)
        self.chart("column", label, [r[0] for r in rows], {label: [r[1] for r in rows]}, cash, True)
        return self.say(*[f"- {a}: **{self.f(n, p)}**" for a, n in rows], self.of(p.where))

    def _cut(self, new, old):
        """A period that is still running is held against the same part of the earlier one."""
        today = self.d.today
        if not new["from"] or not old["from"] or not new["to"] > today or new["size"] != "year" or old["size"] != "year":
            return new, old, False
        gap = int(new["from"][:4]) - int(old["from"][:4])
        d = f"{int(today[:4]) - gap}{today[4:]}".replace("-02-29", "-02-28")
        return {**new, "to": today}, {**old, "to": min(d, old["to"])}, True

    def _periods(self, p, a, b):
        new, old = (a, b) if (a["from"] or "") > (b["from"] or "") else (b, a)
        cn, co, cut = self._cut(new, old)
        of = lambda t: self._sum(type(p)(**{**p.state(), "times": [t]})) or 0
        x, y = of(cn), of(co)
        self.out["value"] = [[self.period([new]), x], [self.period([old]), y]]
        _, label, cash = self.figure(p)
        rows = [(self.period([old]), y), (self.period([new]), x)]
        self.table(self.of(p.where) or label, [(self.t("Period", "अवधि"), "text"), (label, "money" if cash else "qty")], rows)
        move = self.t("more" if x > y else "less", "ज्यादा" if x > y else "कम")
        first = self.t("The same in both.", "दोनों में बराबर।") if x == y else self.t(f"**{self.pc(x, y) if y else 'Up from nothing'}**: {self.f(abs(x - y), p)} {move} in {self.period([new])} than in {self.period([old])}.", f"**{self.pc(x, y) if y else 'पहले कुछ नहीं था'}**: {self.period([old])} के मुकाबले {self.period([new])} में {self.f(abs(x - y), p)} {move}।")
        lines = [first, f"- {self.period([new])}: {self.f(x, p)}", f"- {self.period([old])}: {self.f(y, p)}"]
        if cut:
            full = of(old)
            lines.append(self.t(f"{self.period([new])} is still running, so both are counted up to {self.day(cn['to'])[:5]}. All of {self.period([old])}: {self.f(full, p)}.", f"{self.period([new])} अभी चल रहा है, इसलिए दोनों {self.day(cn['to'])[:5]} तक गिने गए हैं। पूरा {self.period([old])}: {self.f(full, p)}।"))
        p.where and lines.append(self.of(p.where) + ".")
        return self.say(*lines)

    def _pair(self, p):
        """The period asked about and the one before it."""
        today = date.fromisoformat(self.d.today)
        t = p.times[0] if p.times else when.fy(when.fy_of(today))
        if len(p.times) > 1:
            return p.times[0], p.times[1]
        if t["size"] == "month":
            return t, when.month(int(t["from"][:4]) - 1, int(t["from"][5:7]))
        if t.get("label") and "-" in t["label"]:
            return t, when.fy(int(t["from"][:4]) - 1)
        if t.get("label"):
            y = int(t["label"]) - 1
            return t, {"from": f"{y}-01-01", "to": f"{y}-12-31", "label": str(y), "size": "year"}
        if not t["from"]:
            f = when.fy(when.fy_of(today))
            return f, when.fy(int(f["from"][:4]) - 1)
        b = lambda d: (f"{int(d[:4]) - 1}{d[4:]}").replace("-02-29", "-02-28")
        return t, {**t, "from": b(t["from"]), "to": b(t["to"])}

    def do_change(self, p):
        a, b = self._pair(p)
        out = self._periods(p, a, b)
        g = p.group if p.group in ("item", "place", "category", "department") else None
        if g:
            self._movers(p, a, b, g)
        return out

    def _movers(self, p, a, b, g):
        new, old = (a, b) if (a["from"] or "") > (b["from"] or "") else (b, a)
        cn, co, _ = self._cut(new, old)
        x, y = dict(self.grouped(p, g, times=[cn])), dict(self.grouped(p, g, times=[co]))
        rows = sorted(((k, y.get(k) or 0, x.get(k) or 0) for k in set(x) | set(y)), key=lambda r: -abs(r[2] - r[1]))
        _, label, cash = self.figure(p)
        ty = "money" if cash else "qty"
        self.table(f"{label}: {self.period([old])} → {self.period([new])}", [(WORD[g][self.hi], "text"), (self.period([old]), ty), (self.period([new]), ty), (self.t("Change", "बदलाव"), ty)], [(self.name(g, k), o, n, n - o) for k, o, n in rows])
        return rows

    def do_why(self, p):
        a, b = self._pair(p)
        if p.measure == "quantity" and self.info.get("values") and not p.where:
            pass
        self._periods(p, a, b)
        text = self.out["text"].split("\n")[:3]
        x, y = self.out["value"][0][1], self.out["value"][1][1]
        up = x > y
        lines = []
        for g in ("item", "place"):
            if g in p.where and len(p.where[g]) == 1:
                continue
            rows = [r for r in self._movers(p, a, b, g) if (r[2] > r[1]) == up and r[2] != r[1]][:3]
            if rows:
                lines.append(self.t(f"Most of it by {WORD[g][0].lower()}: ", f"{WORD[g][1]} के हिसाब से मुख्य बदलाव: ") + ", ".join(f"{self.name(g, k)} ({'+' if n > o else '−'}{self.f(abs(n - o), p, False)})" for k, o, n in rows) + ".")
        lines.append(self.t("The register shows where the change comes from, not the reason behind it.", "रजिस्टर बताता है कि बदलाव कहाँ हुआ, उसके पीछे का कारण नहीं।"))
        return self.say(*text, *lines)

    def do_share(self, p):
        """What part of all goods went to a place, or what part of what a place got was one item."""
        sql, label, cash = self.figure(p)
        # The first name in the question is the whole: "what percent of saris went to Babina"
        keys = list(reversed(p.where))
        if not keys:
            p.group = p.group or "category"
            p.kind = "list"
            rows = self.grouped(p, p.group)
            total = sum(r[1] for r in rows) or 1
            self.out["value"] = [[k, 100 * n / total] for k, n in rows]
            self.table(self.head(p), [(WORD[p.group][self.hi], "text"), (label, "money" if cash else "qty"), ("%", "text")], [(self.name(p.group, k), n, f"{100 * n / total:.1f}%") for k, n in rows])
            self.chart("pie", label, [self.name(p.group, k) for k, _ in rows], {label: [n for _, n in rows]}, cash)
            return self.say(*[f"- {self.name(p.group, k)}: **{100 * n / total:.1f}%** ({self.f(n, p, False)})" for k, n in rows[:8]], self.head(p) + ".")
        part = self._sum(p) or 0
        lines = []
        for k in keys:
            rest = {x: v for x, v in p.where.items() if x != k}
            whole = self._sum(type(p)(**{**p.state(), "where": rest})) or 0
            if whole:
                of = self.of(rest) or self.t("everything", "सब कुछ")
                lines.append(self.t(f"**{100 * part / whole:.1f}%** of {of}: {self.of({k: p.where[k]})} is {self.f(part, p, False)} of {self.f(whole, p)}.", f"{of} का **{100 * part / whole:.1f}%**: {self.of({k: p.where[k]})} {self.f(part, p, False)}, कुल {self.f(whole, p)} में से।"))
                self.out.setdefault("value", 100 * part / whole)
        return self.say(*lines, self.head(p) + ".") if lines else self.nothing(p)

    def do_average(self, p):
        sql, label, cash = self.figure(p)
        w, a = self.where(p)
        total = self._sum(p)
        if not total:
            return self.nothing(p)
        per = next((g for g in (p.group, p.split) if g in when_groups() or g in ("place", "person", "supplier") and g in self.d.columns[p.side]), None)
        if per in when_groups():
            first, last = self.d.rows(f"SELECT MIN(date), MAX(date) FROM {p.side}{w}", a)[1][0]
            t = p.times[0] if len(p.times) == 1 else {}
            first, last = t.get("from") or first, min(t.get("to") or last, self.d.today)
            x, y = date.fromisoformat(first), date.fromisoformat(last)
            n = {"month": (y.year - x.year) * 12 + y.month - x.month + 1, "year": when.fy_of(y) - when.fy_of(x) + 1, "day": (y - x).days + 1, "week": (y - x).days // 7 + 1, "quarter": ((y.year - x.year) * 12 + y.month - x.month) // 3 + 1}[per]
        elif per:
            n = self.d.one(f"SELECT COUNT(DISTINCT {self.column(per)}) FROM {p.side}{w}", a)
        else:
            n = self.d.one(f"SELECT COUNT(DISTINCT id) FROM {p.side}{w}", a)
        if not n:
            p.group, per, n = None, None, self.d.one(f"SELECT COUNT(DISTINCT id) FROM {p.side}{w}", a)
        self.out["value"] = total / n
        each = self.t(f"per {WORD[per][0].lower() if per != 'year' else 'financial year'}", f"हर {WORD[per][1]}") if per else self.t("per gate pass" if p.side == "sent" else "per entry", "हर गेट पास" if p.side == "sent" else "हर एंट्री")
        many = self.t(MANY[per][0] if per else "gate passes" if p.side == "sent" else "entries", MANY[per][1] if per else "गेट पास")
        return self.say(self.t(f"On average **{self.f(round(total / n, 1 if total / n < 100 else 0), p)}** {each}.", f"औसतन {each} **{self.f(round(total / n, 1 if total / n < 100 else 0), p)}**।"), self.t(f"That is {self.f(total, p)} divided by {num(n)} {many}.", f"यानी {self.f(total, p)}, {num(n)} {many} में बांटा।"), self.head(p) + ".")

    # ---------- single entries ----------

    def _entries(self, p, sql_order, limit, side=None, where=None, only=False):
        side = side or p.side
        w, a = where or self.where(p, table=side)
        ids = self.d.rows(f"SELECT id, MAX(date), SUM(quantity) q FROM {side}{w} GROUP BY id ORDER BY {sql_order} LIMIT {limit}", a)[1]
        rows = []
        for i, *_ in ids:
            cols = "date, vr, gate_pass, place, item, quantity, person, delivery, vehicle, driver, entered_by, value" if side == "sent" else "date, vr, bill_no, COALESCE(supplier, place), item, quantity, NULL, kind, NULL, NULL, entered_by, NULL"
            # "only": just the lines asked about, not the whole gate pass
            r = self.d.rows(f"SELECT {cols} FROM {side}{w}" if only else f"SELECT {cols} FROM {side} WHERE id = ?", a if only else [i])[1]
            rows.append({"id": i, "side": side, "date": r[0][0], "vr": [x[1] for x in r], "no": r[0][2], "who": r[0][3], "goods": [(x[4], x[5]) for x in r], "person": r[0][6], "state": r[0][7], "by": r[0][10], "value": sum(x[11] or 0 for x in r), "car": ", ".join(filter(None, r[0][8:10]))})
        return rows

    def _goods(self, e, most=6):
        s = ", ".join(f"{self.name('item', i)} {num(q)}" for i, q in e["goods"][:most])
        return s + (" …" if len(e["goods"]) > most else "")

    def _show(self, es, title):
        side = es[0]["side"]
        who = self.t("Place", "जगह") if side == "sent" else self.t("Party", "पार्टी")
        no = self.t("Gate pass", "गेट पास") if side == "sent" else self.t("Bill no.", "बिल नंबर")
        self.table(title, [(self.t("Date", "तारीख"), "text"), (self.t("VR no.", "वीआर नंबर"), "text"), (who, "text"), (self.t("Items", "सामान"), "text"), (self.t("Quantity", "संख्या"), "qty"), (no, "text")],
                   [(self.day(e["date"]), e["vr"][0] + (" …" if len(e["vr"]) > 1 else "") if e["vr"][0] else "", self.name("place", e["who"]), self._goods(e, 20), sum(q for _, q in e["goods"]), str(e["no"] or "")) for e in es])
        self.out["table"]["ids"] = [[e["side"], e["id"]] for e in es]

    def _tell(self, e):
        return f"**{self.day(e['date'])}**, {self.name('place', e['who'])}: {self._goods(e)}" + (self.t(f" (gate pass {e['no']})", f" (गेट पास {e['no']})") if e["no"] and e["side"] == "sent" else "") + "."

    def do_entries(self, p):
        if p.times and not p.order and not p.limit:
            limit = 50
        else:
            limit = min(p.limit or 5, 50)
        es = self._entries(p, "2 DESC, 1 DESC", limit)
        if not es:
            return self.nothing(p)
        self.out["value"] = [e["id"] for e in es]
        self._show(es, self.head(p))
        one = len(es) == 1
        if one:
            self.link("entry", side=es[0]["side"], id=es[0]["id"])
        return self.say((self.t("The newest: ", "सबसे नई: ") if not one else "") + self._tell(es[0]), "" if one else self.t(f"{len(es)} entries are in the table. {self.head(p)}.", f"तालिका में {len(es)} एंट्रियां हैं। {self.head(p)}।"))

    def do_when(self, p):
        first = p.extra.get("end") == "first"
        es = self._entries(p, "2, 1" if first else "2 DESC, 1 DESC", 1)
        if not es:
            return self.nothing(p)
        e = es[0]
        self.out["value"] = e["date"]
        self.link("entry", side=e["side"], id=e["id"])
        ago = (date.fromisoformat(self.d.today) - date.fromisoformat(e["date"])).days
        n = self.d.one(f"SELECT COUNT(DISTINCT date) FROM {p.side}{self.where(p)[0]}", self.where(p)[1])
        return self.say((self.t("The first time: ", "पहली बार: ") if first else self.t("The last time: ", "आखिरी बार: ")) + self._tell(e), self.t(f"That was {ago} day{'s' * (ago != 1)} ago. There {'are' if n != 1 else 'is'} {n} day{'s' * (n != 1)} with such entries.", f"यह {ago} दिन पहले था। ऐसी एंट्रियां कुल {n} दिन हैं।") if ago >= 0 else "", self.head(p) + ".")

    def do_biggest(self, p):
        cash = p.measure == "value" and p.side == "sent"
        w, a = self.where(p)
        by = "SUM(value)" if cash else "SUM(quantity)"
        n = p.limit or 5
        ids = self.d.list(f"SELECT id FROM {p.side}{w} GROUP BY id ORDER BY {by} {'ASC' if p.order == 'least' else 'DESC'} LIMIT {n}", a)
        if not ids:
            return self.nothing(p)
        es = [self._entries(p, "1", 1, where=(w + (" AND" if w else " WHERE") + " id = ?", a + [i]), only=True)[0] for i in ids]
        size = lambda e: e["value"] if cash else sum(q for _, q in e["goods"])
        self.out["value"] = size(es[0])
        self._show(es, self.head(p))
        self.link("entry", side=es[0]["side"], id=es[0]["id"])
        return self.say((self.t("The smallest single entry: ", "सबसे छोटी एक एंट्री: ") if p.order == "least" else self.t("The largest single entry: ", "सबसे बड़ी एक एंट्री: ")) + f"**{self.f(size(es[0]), p)}**.", self._tell(es[0]), self.head(p) + ".")

    def do_entry(self, p):
        for side in ("sent", "received"):
            if side not in self.d.columns:
                continue
            col = "vr" if isinstance(p.number, str) else "gate_pass"
            if col not in self.d.columns[side]:
                continue
            n = re.sub(r"-0+(?=\d)", "-", p.number) if col == "vr" else p.number
            i = self.d.one(f"SELECT id FROM {side} WHERE {col} = ? LIMIT 1", [n])
            if i:
                e = self._entries(p, "1", 1, side, (" WHERE id = ?", [i]))[0]
                self.out["value"] = i
                self._show([e], str(n))
                self.link("entry", side=side, id=i)
                more = [self.t(f"Person: {self.name('person', e['person'])}.", f"व्यक्ति: {self.name('person', e['person'])}।") if e["person"] else "", self.t(f"Entered by {e['by']}.", f"{e['by']} ने भरा।") if e["by"] else "", self.t(f"Value: Rs. {money(e['value'])}.", f"मूल्य: रु. {money(e['value'])}।") if e["value"] and self.info.get("values") else ""]
                kind = self.t("Goods sent", "माल गया") if side == "sent" else self.t("Goods received", "माल आया")
                return self.say(f"{kind}: " + self._tell(e), " ".join(filter(None, more)))
        self.out["none"] = True
        return self.say(self.t(f"I found no entry with the number {p.number} that you may see.", f"नंबर {p.number} की कोई एंट्री नहीं मिली जो आप देख सकते हैं।"))

    def do_drafts(self, p):
        rows = self.d.rows("SELECT date, place, group_concat(item || ' ' || CAST(quantity AS INTEGER), ', '), id, status FROM drafts GROUP BY id ORDER BY date DESC")[1] if self.d.has("drafts") else []
        self.out["value"] = len(rows)
        if not rows:
            return self.say(self.t("There are no unfinished entries.", "कोई अधूरी एंट्री नहीं है।"))
        self.table(self.t("Unfinished entries", "अधूरी एंट्रियां"), [(self.t("Date", "तारीख"), "text"), (self.t("Place", "जगह"), "text"), (self.t("Items", "सामान"), "text")], [(self.day(d), self.name("place", pl), g) for d, pl, g, *_ in rows])
        self.out["table"]["ids"] = [["sent", r[3]] for r in rows]
        return self.say(self.t(f"**{len(rows)} entries** are not finished. They do not count in the stock yet.", f"**{len(rows)} एंट्रियां** अधूरी हैं। वे अभी स्टॉक में नहीं गिनी गई हैं।"))

    def do_delivery(self, p):
        w, a = self.where(p)
        rows = self.d.rows(f"SELECT delivery, COUNT(DISTINCT id) FROM sent{w}{' AND' if w else ' WHERE'} delivery IS NOT NULL GROUP BY 1", a)[1]
        got = dict(rows)
        words = {"pending": self.t("still in the store", "अभी स्टोर में"), "dispatched": self.t("on the way", "रास्ते में"), "delivered": self.t("delivered", "पहुंच गए")}
        self.out["value"] = got.get("pending", 0)
        es = self._entries(p, "2, 1", 50, where=(w + (" AND" if w else " WHERE") + " delivery IN ('pending', 'dispatched')", a))
        if es:
            self._show(es, self.t("Not delivered yet", "अभी नहीं पहुंचे"))
        self.link("dispatch")
        if not got:
            return self.say(self.t("No gate pass is followed in dispatch and delivery yet. Entries from the old sheet have no delivery record.", "डिस्पैच में अभी कोई गेट पास नहीं है। पुरानी शीट की एंट्रियों में डिलीवरी दर्ज नहीं है।"))
        return self.say(self.t("Gate passes: ", "गेट पास: ") + ", ".join(f"**{got.get(k, 0)}** {words[k]}" for k in words) + ".")

    # ---------- stock ----------

    def do_stock(self, p):
        w, a = self.where(p, [], table="stock")
        day = p.times[-1] if p.times else None
        today = self.d.today
        on = day["to"] if day and day["to"] and day["to"] < today else None
        rows = self.d.rows(f"SELECT item, category, in_stock, minimum, unit, price, active FROM stock{w}", a)[1]
        if on:
            then = dict(self.d.rows("SELECT item, SUM(quantity) FROM moves WHERE date <= ? GROUP BY 1", [on])[1])
            rows = [(r[0], r[1], then.get(r[0], 0) or 0, *r[3:]) for r in rows]
        rows = [r for r in rows if r[6] or r[2]]
        if not rows:
            return self.say(self.t("No stock is kept of this.", "इसका स्टॉक नहीं रखा जाता।"))
        when_ = self.t(f"At the end of {self.day(on)}", f"{self.day(on)} के अंत में") if on else self.t("Now", "अभी")
        self.link("stock")
        low = lambda r: r[2] <= 0 or (r[3] and r[2] < r[3])
        if p.extra.get("worth"):
            has = [(r[0], r[2], r[5], (r[5] or 0) * max(0, r[2])) for r in rows]
            total = sum(h[3] for h in has)
            self.out["value"] = total
            self.table(self.t("Value of the stock at today's donation price", "आज की दान कीमत पर स्टॉक का मूल्य"), [(WORD["item"][self.hi], "text"), (self.t("In stock", "स्टॉक में"), "qty"), (self.t("Price", "कीमत"), "money"), (self.t("Value", "मूल्य"), "money")], [(self.name("item", h[0]), *h[1:]) for h in sorted(has, key=lambda h: -h[3])], None)
            no = [self.name("item", h[0]) for h in has if h[2] is None and h[1] > 0]
            return self.say(f"{when_}: **{self.t('Rs.', 'रु.')} {money(total)}**, " + self.t("at today's donation price.", "आज की दान कीमत पर।"), self.t("No price is set for: ", "इनकी कीमत नहीं है: ") + ", ".join(no) + "." if no else "")
        if p.extra.get("low"):
            rows = [r for r in rows if low(r)]
            if not rows:
                self.out["value"] = []
                return self.say(self.t("No item is empty or below its minimum.", "कोई सामान खाली या न्यूनतम से कम नहीं है।"))
        if p.than:
            rows = [r for r in rows if (r[2] > p.than[1] if p.than[0] == ">" else r[2] < p.than[1])]
        if p.order:
            rows.sort(key=lambda r: r[2], reverse=p.order == "most")
            if p.order == "least":
                rows = [r for r in rows if r[2] > 0] + [r for r in rows if r[2] <= 0]
            rows = rows[:p.limit or 10]
        self.out["value"] = rows[0][2] if len(rows) == 1 else [[r[0], r[2]] for r in rows]
        unit = lambda r: self.t("sq ft", "वर्ग फुट") if r[4] == "sqft" else self.t("pieces", "नग")
        if len(rows) > 1:
            self.table(self.t("Stock", "स्टॉक") + ", " + when_.lower(), [(WORD["item"][self.hi], "text"), (WORD["category"][self.hi], "text"), (self.t("In stock", "स्टॉक में"), "qty")] + ([(self.t("Minimum", "न्यूनतम"), "qty")] if any(r[3] for r in rows) else []), [(self.name("item", r[0]), self.name("category", r[1]), r[2]) + ((r[3],) if any(x[3] for x in rows) else ()) for r in rows], sum(r[2] for r in rows) if not p.order and not p.extra.get("low") else None)
        if len(rows) == 1:
            r = rows[0]
            return self.say(f"{when_}: **{num(r[2])} {unit(r)}** {self.name('item', r[0])}." + (self.t(" That is below the minimum.", " यह न्यूनतम से कम है।") if low(r) and r[2] > 0 else ""))
        if p.order and not p.than:
            r = rows[0]
            return self.say(f"{when_}: " + self.t("the least" if p.order == "least" else "the most", "सबसे कम" if p.order == "least" else "सबसे ज्यादा") + f" **{self.name('item', r[0])}**, {num(r[2])} {unit(r)}.")
        if p.group in ("category", "department") and not p.extra.get("low"):
            sums = {}
            col = self.d.rows(f"SELECT item, {p.group} FROM stock")[1] if p.group in self.d.columns["stock"] else [(r[0], r[1]) for r in rows]
            of = dict(col)
            for r in rows:
                sums[of.get(r[0])] = sums.get(of.get(r[0]), 0) + r[2]
            rank = sorted(sums.items(), key=lambda x: -x[1])
            self.out["value"] = [list(x) for x in rank]
            self.table(self.t("Stock", "स्टॉक") + ", " + when_.lower(), [(WORD[p.group][self.hi], "text"), (self.t("In stock", "स्टॉक में"), "qty")], [(self.name(p.group, k), n) for k, n in rank])
            return self.say(self.t(f"{when_}: **{num(sum(sums.values()))}** in all.", f"{when_}: कुल **{num(sum(sums.values()))}**।"), *[f"- {self.name(p.group, k)}: {num(n)}" for k, n in rank])
        lines = [f"{when_}: " + (self.t(f"**{self.many(len(rows), 'item')}** empty or below the minimum:", f"**{len(rows)} सामान** खाली या न्यूनतम से कम हैं:") if p.extra.get("low") else self.t(f"**{num(sum(r[2] for r in rows))}** in all, {len(rows)} items.", f"कुल **{num(sum(r[2] for r in rows))}**, {len(rows)} सामान।"))]
        lines += [f"- {self.name('item', r[0])}: {num(r[2])}" for r in rows[:8]]
        len(rows) > 8 and lines.append(self.t(f"and {len(rows) - 8} more in the table.", f"और {len(rows) - 8} तालिका में।"))
        return self.say(*lines)

    def do_price(self, p):
        if not self.d.has("prices"):
            self.out["denied"] = True
            return self.say(self.t("You do not have the permission to see prices.", "आपको कीमतें देखने की अनुमति नहीं है।"))
        if p.extra.get("moved") == "price":
            rows = []
            for i in p.where.get("item") or self.d.list("SELECT DISTINCT item FROM prices"):
                old = self.d.rows("SELECT price, from_date FROM prices WHERE item = ? ORDER BY from_date", [i])[1]
                rows += [(i, x[0], y[0], y[1]) for x, y in zip(old, old[1:]) if x[0] != y[0] and (not p.times or p.times[0]["from"] and p.times[0]["from"] <= y[1] <= p.times[0]["to"])]
            rows.sort(key=lambda r: r[3], reverse=True)
            self.out["value"] = [[r[0], r[2]] for r in rows]
            if not rows:
                return self.say(self.t("No price changed: ", "कोई कीमत नहीं बदली: ") + self.period(p.times) + ".")
            self.table(self.t("Price changes", "कीमत में बदलाव"), [(WORD["item"][self.hi], "text"), (self.t("From", "से"), "text"), (self.t("Before", "पहले"), "money"), (self.t("After", "बाद में"), "money")], [(self.name("item", i), self.day(d), x, y) for i, x, y, d in rows])
            return self.say(self.t(f"**{len(rows)} price change{'s' * (len(rows) != 1)}**, the newest first:", f"**{len(rows)} बार** कीमत बदली, सबसे नई पहले:"), *[f"- {self.name('item', i)}: {self.t('Rs.', 'रु.')} {num(x)} → {num(y)}, {self.day(d)}" for i, x, y, d in rows[:8]])
        w, a = self.where(p, [], table="stock")
        items = self.d.list(f"SELECT item FROM stock{w}", a) if self.d.has("stock") else p.where.get("item") or self.d.list("SELECT DISTINCT item FROM prices")
        day = p.times[-1]["to"] if p.times else self.d.today
        rows = []
        for i in items:
            r = self.d.rows("SELECT price, from_date, to_date FROM prices WHERE item = ? AND from_date <= ? AND (to_date IS NULL OR to_date >= ?) ORDER BY from_date DESC LIMIT 1", [i, day, day])[1]
            rows.append((i, *(r[0] if r else (None, None, None))))
        if p.order:
            rows = sorted([r for r in rows if r[1] is not None], key=lambda r: r[1], reverse=p.order == "most")
        if not rows:
            return self.say(self.t("No price is set for this.", "इसकी कीमत नहीं है।"))
        self.out["value"] = rows[0][1] if len(rows) == 1 else [[r[0], r[1]] for r in rows]
        if len(rows) == 1:
            i, n, since, _ = rows[0]
            old = self.d.rows("SELECT price, from_date, to_date FROM prices WHERE item = ? ORDER BY from_date", [i])[1]
            len(old) > 1 and self.table(self.t("Prices of ", "कीमतें: ") + self.name("item", i), [(self.t("From", "से"), "text"), (self.t("To", "तक"), "text"), (self.t("Price", "कीमत"), "money")], [(self.day(f), self.day(t) if t else "", x) for x, f, t in old])
            return self.say(self.t(f"**Rs. {num(n)}** for one {self.name('item', i)}, since {self.day(since)}.", f"एक {self.name('item', i)} की कीमत **रु. {num(n)}**, {self.day(since)} से।") if n is not None else self.t(f"No price is set for {i} on {self.day(day)}.", f"{self.day(day)} को {self.name('item', i)} की कीमत नहीं है।"))
        self.table(self.t("Prices on ", "कीमतें, ") + self.day(day), [(WORD["item"][self.hi], "text"), (self.t("Price", "कीमत"), "money")], [(self.name("item", r[0]), r[1]) for r in rows])
        if p.order:
            return self.say(self.t("The highest price: " if p.order == "most" else "The lowest price: ", "सबसे ज्यादा कीमत: " if p.order == "most" else "सबसे कम कीमत: ") + f"**{self.name('item', rows[0][0])}**, {self.t('Rs.', 'रु.')} {num(rows[0][1])}.")
        return self.say(*[f"- {self.name('item', r[0])}: " + (f"{self.t('Rs.', 'रु.')} {num(r[1])}" if r[1] is not None else self.t("no price", "कीमत नहीं")) for r in rows[:10]], self.t(f"and {len(rows) - 10} more in the table.", f"और {len(rows) - 10} तालिका में।") if len(rows) > 10 else "")

    # ---------- analysis ----------

    def do_outlook(self, p):
        rows = self.d.rows("SELECT item, have, need, lasts_until, to_order, state FROM outlook")[1] if self.d.has("outlook") else []
        pick = set(self.d.list("SELECT item FROM stock" + self.where(p, [], table="stock")[0], self.where(p, [], table="stock")[1])) if p.where and self.d.has("stock") else None
        rows = [r for r in rows if pick is None or r[0] in pick]
        fc = self.d.rows("SELECT month, expected, low, high, figure, error FROM forecast")[1] if self.d.has("forecast") and not p.where else []
        lines = []
        if rows:
            self.table(self.t("How long the stock will last", "स्टॉक कब तक चलेगा"), [(WORD["item"][self.hi], "text"), (self.t("In stock", "स्टॉक में"), "qty"), (self.t("Need in 12 months", "12 महीने की जरूरत"), "qty"), (self.t("Lasts until", "कब तक"), "text"), (self.t("To order", "मंगाना है"), "qty")], [(self.name("item", r[0]), r[1], r[2], self._until(r), r[4] or None) for r in rows])
        self.out["value"] = [[r[0], r[4]] for r in rows]
        if len(rows) == 1:
            i, have, need, until, order, state = rows[0]
            lines.append(self.t(f"{i}: **{num(have)}** in stock, about {num(need)} needed in the next 12 months.", f"{self.name('item', i)}: स्टॉक में **{num(have)}**, अगले 12 महीनों में करीब {num(need)} चाहिए।"))
            lines.append(self.t(f"It lasts until about {until}. To cover the year, order about **{num(order)}**.", f"यह करीब {until} तक चलेगा। साल भर के लिए करीब **{num(order)}** मंगाएं।") if until and order else self.t("That is enough for the year." if need else "It was not given in the last two years.", "यह साल भर के लिए काफी है।" if need else "पिछले दो साल में यह नहीं दिया गया।"))
        elif rows:
            soon = [r for r in rows if r[5] in ("soon", "out")]
            lines.append(self.t(f"**{self.many(len(soon), 'item')}** need{'s' * (len(soon) == 1)} new stock soon:" if soon else "No item runs out soon.", f"**{len(soon)} सामान** जल्दी मंगाने हैं:" if soon else "कोई सामान जल्दी खत्म नहीं हो रहा।"))
            lines += [self.t(f"- {self.name('item', r[0])}: {num(r[1])} in stock, order about **{num(r[4])}**", f"- {self.name('item', r[0])}: स्टॉक में {num(r[1])}, करीब **{num(r[4])}** मंगाएं") for r in soon[:8]]
        if fc:
            cash = fc[0][4] == "value"
            say = lambda n: (self.t("Rs. ", "रु. ") if cash else "") + money(n)
            lines.append(self.t("Expected to be given: ", "दिए जाने का अनुमान: ") + ", ".join(f"{self.name('month', m)} {say(e)}" for m, e, *_ in fc[:3]) + ".")
            lines.append(self.t(f"These are estimates from earlier years. In tests they were off by {100 * fc[0][5]:.0f}% on average.", f"ये पिछले सालों से लगाए अनुमान हैं। जांच में औसतन {100 * fc[0][5]:.0f}% का अंतर रहा।"))
            if p.times:     # "next month?": the estimate for the months is what was asked
                lines = lines[-2:] + lines[:-2]
        elif rows:
            lines.append(self.t("The need is estimated from the last two years.", "जरूरत का अनुमान पिछले दो साल से लगाया गया है।"))
        self.link("dashboard")
        return self.say(*lines) if lines else self.say(self.t("There is not enough history for an estimate.", "अनुमान के लिए पुराना हिसाब काफी नहीं है।"))

    def _until(self, r):
        return r[3] or (self.t("over two years", "दो साल से ज्यादा") if r[2] else self.t("not used", "इस्तेमाल नहीं"))

    def do_summary(self, p):
        t = p.times[0] if p.times else when.fy(when.fy_of(date.fromisoformat(self.d.today)))
        p.times = [t]
        cash = bool(self.info.get("values"))
        w, a = self.where(p)
        q, v, docs, places, items = self.d.rows(f"SELECT SUM(quantity), SUM(value), COUNT(DISTINCT id), COUNT(DISTINCT place), COUNT(DISTINCT item) FROM sent{w}", a)[1][0]
        if not docs:
            return self.nothing(p)
        self.out["value"] = q
        came = self._sum(type(p)(**{**p.state(), "side": "received"})) if self.d.has("received") else None
        lines = [f"**{self.period([t])}**: " + self.t(f"{num(q)} pieces" + (f" worth Rs. {money(v or 0)}" if cash else "") + f" were given to {self.many(places, 'place')} on {self.docs(docs, p)}.", f"{places} जगहों को {num(docs)} गेट पास पर {num(q)} नग" + (f", मूल्य रु. {money(v or 0)}," if cash else "") + " दिए गए।")]
        q_ = type(p)(**{**p.state(), "measure": "value" if cash else "quantity"})
        for g in ("place", "item"):
            r = [x for x in self.grouped(q_, g, limit=4) if x[0] not in UNKNOWN][:3]
            lines.append("- " + self.t(f"Most {'to' if g == 'place' else 'of'}: ", "सबसे ज्यादा जगह: " if g == "place" else "सबसे ज्यादा सामान: ") + ", ".join(f"{self.name(g, k)} ({self.f(n, q_, False)})" for k, n in r) + ".")
        months = self.grouped(q_, "month")
        months and lines.append("- " + self.t(f"Busiest month: {self.name('month', months[0][0])}.", f"सबसे व्यस्त महीना: {self.name('month', months[0][0])}।"))
        came is not None and lines.append("- " + self.t(f"Goods received: {num(came or 0)}.", f"माल आया: {num(came or 0)}।"))
        a_, b_ = self._pair(p)
        cn, co, cut = self._cut(a_, b_)
        x, y = (self._sum(type(p)(**{**q_.state(), "times": [z]})) or 0 for z in (cn, co))
        y and lines.append("- " + self.t(f"Against {'the same months of ' if cut else ''}{self.period([b_])}: {self.pc(x, y)}.", f"{self.period([b_])} {'के इन्हीं महीनों ' if cut else ''}के मुकाबले: {self.pc(x, y)}।"))
        if self.d.has("findings") and t == when.fy(when.fy_of(date.fromisoformat(self.d.today))):
            lines += [f"- {x} {y}".strip() for k, x, y in self.d.rows("SELECT kind, text, more FROM findings WHERE kind = 'warn'")[1][:2]]
        rows = [r for r in self.grouped(q_, "item")]
        _, label, c = self.figure(q_)
        self.table(self.head(q_), [(WORD["item"][self.hi], "text"), (label, "money" if c else "qty")], [(self.name("item", k), n) for k, n in rows])
        self.link("dashboard")
        return self.say(*lines)

    def do_profile(self, p):
        """All about one item, place, party or person."""
        k = next((k for k in ("item", "place", "supplier", "person", "category", "department", "vehicle", "driver", "user", "district") if k in p.where), None)
        if not k:
            return self.do_unknown(p)
        if k == "supplier":
            p.side = "received"
        w, a = self.where(p)
        q, docs, first, last = self.d.rows(f"SELECT SUM(quantity), COUNT(DISTINCT id), MIN(date), MAX(date) FROM {p.side}{w}", a)[1][0]
        lines = [f"**{self.of(p.where)}**"]
        if k in ("item", "category", "department") and self.d.has("stock"):
            sw, sa = self.where(p, [], table="stock")
            s = self.d.rows(f"SELECT SUM(in_stock), COUNT(*), MAX(price) FROM stock{sw}", sa)[1][0]
            if s[1]:
                lines.append("- " + self.t(f"In stock now: **{num(s[0] or 0)}**", f"अभी स्टॉक में: **{num(s[0] or 0)}**") + (self.t(f", price Rs. {num(s[2])}", f", कीमत रु. {num(s[2])}") if s[1] == 1 and s[2] else "") + ".")
        if not docs:
            lines.append("- " + self.t("No entries.", "कोई एंट्री नहीं।"))
            return self.say(*lines)
        self.out["value"] = q
        now = when.fy(when.fy_of(date.fromisoformat(self.d.today)))
        this = self._sum(type(p)(**{**p.state(), "times": [now]})) or 0
        word = self.t("Given in all" if p.side == "sent" else "Received in all", "कुल दिया" if p.side == "sent" else "कुल आया")
        lines.append(f"- {word}: **{num(q)}**, " + self.t(f"in {num(docs)} entries from {self.day(first)} to {self.day(last)}.", f"{num(docs)} एंट्रियों में, {self.day(first)} से {self.day(last)} तक।"))
        p.times or lines.append("- " + self.t(f"This financial year: {num(this)}.", f"इस वित्तीय वर्ष: {num(this)}।"))
        if p.side == "sent" and self.info.get("values"):
            v = self.d.one(f"SELECT SUM(value) FROM sent{w}", a)
            v and lines.append("- " + self.t(f"Donation value: Rs. {money(v)}.", f"दान का मूल्य: रु. {money(v)}।"))
        other = "item" if k not in ("item", "category", "department") else "place"
        rows = [r for r in self.grouped(p, other) if r[0] not in UNKNOWN]
        rows and lines.append("- " + self.t(f"Most {'to' if other == 'place' else 'of it'}: ", "सबसे ज्यादा: ") + ", ".join(f"{self.name(other, x)} ({num(n)})" for x, n in rows[:3]) + ".")
        years = self.grouped(p, "year", "name")
        _, label, _ = self.figure(p)
        self.chart("column", label, [y for y, _ in years], {label: [n for _, n in years]}, False, True)
        len(rows) > 1 and self.table(self.head(p), [(WORD[other][self.hi], "text"), (label, "qty")], [(self.name(other, x), n) for x, n in rows])
        return self.say(*lines)

    def do_unusual(self, p):
        """Lines far above what is usual for the same item, by the median, which a few big ones cannot move."""
        import statistics as st
        w, a = self.where(p)
        rows = self.d.rows(f"SELECT item, quantity, date, vr, place, id FROM sent{w}", a)[1]
        by = {}
        for r in rows:
            by.setdefault(r[0], []).append(r)
        odd = []
        for i, rs in by.items():
            if len(rs) < 12:
                continue
            q = [r[1] for r in rs]
            m = st.median(q)
            mad = st.median(abs(x - m) for x in q) or max(1, m * .25)
            for r in rs:
                z = .6745 * (r[1] - m) / mad
                if z > 8 and r[1] >= 5 * max(1, m):
                    odd.append((r[1] / max(1, m), r, m))
        odd.sort(key=lambda o: o[1][2], reverse=True)
        self.out["value"] = len(odd)
        no = self.d.rows("SELECT SUM(person IS NULL), SUM(value IS NULL), SUM(place = 'Not recorded'), COUNT(*) FROM sent")[1][0]
        lines = [self.t(f"**{len(odd)} lines** are far above what is usual for the item. They need not be wrong, but are worth a look.", f"**{len(odd)} लाइनें** उस सामान की आम संख्या से बहुत ज्यादा हैं। जरूरी नहीं कि गलत हों, पर देख लें।") if odd else self.t("No quantity stands out.", "कोई संख्या असामान्य नहीं है।")]
        lines += [self.t(f"- {self.day(r[2])}, {self.name('place', r[4])}: {self.name('item', r[0])} **{num(r[1])}** (usual: {num(m)})", f"- {self.day(r[2])}, {self.name('place', r[4])}: {self.name('item', r[0])} **{num(r[1])}** (आम तौर पर {num(m)})") for _, r, m in odd[:5]]
        if odd:
            self.table(self.t("Unusually large", "असामान्य रूप से ज्यादा"), [(self.t("Date", "तारीख"), "text"), (self.t("VR no.", "वीआर नंबर"), "text"), (WORD["place"][self.hi], "text"), (WORD["item"][self.hi], "text"), (self.t("Quantity", "संख्या"), "qty"), (self.t("Usual", "आम तौर पर"), "qty")], [(self.day(r[2]), r[3], self.name("place", r[4]), self.name("item", r[0]), r[1], m) for _, r, m in odd])
            self.out["table"]["ids"] = [["sent", r[5]] for _, r, _ in odd]
        lines.append(self.t(f"Gaps: {num(no[0] or 0)} of {num(no[3])} lines have no person" + (f", {num(no[1] or 0)} no price" if self.info.get("values") else "") + f", {num(no[2] or 0)} no place.", f"कमियां: {num(no[3])} में से {num(no[0] or 0)} लाइनों में व्यक्ति नहीं है" + (f", {num(no[1] or 0)} में कीमत नहीं" if self.info.get("values") else "") + f", {num(no[2] or 0)} में जगह नहीं।"))
        return self.say(*lines)

    def do_together(self, p):
        w, a = self.where(p, skip=("item", "category"))
        docs = {}
        for i, item in self.d.rows(f"SELECT DISTINCT id, item FROM sent{w}", a)[1]:
            docs.setdefault(i, set()).add(item)
        n, pair = {}, {}
        for s in docs.values():
            for x in s:
                n[x] = n.get(x, 0) + 1
                for y in s:
                    if x < y:
                        pair[x, y] = pair.get((x, y), 0) + 1
        want = set(p.where.get("item", []))
        rows = sorted(((x, y, c, c / min(n[x], n[y])) for (x, y), c in pair.items() if c >= 3 and (not want or want & {x, y})), key=lambda r: -r[2])[:15]
        self.out["value"] = [[x, y, c] for x, y, c, _ in rows]
        if not rows:
            return self.say(self.t("No goods go together often.", "कोई सामान अक्सर एक साथ नहीं जाता।"))
        self.table(self.t("On the same gate pass", "एक ही गेट पास पर"), [(self.t("Item", "सामान"), "text"), (self.t("With", "के साथ"), "text"), (self.t("Gate passes", "गेट पास"), "qty")], [(self.name("item", x), self.name("item", y), c) for x, y, c, _ in rows])
        return self.say(self.t("These go on the same gate pass most often:", "ये सबसे ज्यादा एक ही गेट पास पर जाते हैं:"), *[f"- {self.name('item', x)} + {self.name('item', y)}: {self.t(f'{c} times', f'{c} बार')}" for x, y, c, _ in rows[:5]])

    # ---------- without figures ----------

    def do_guide(self, p):
        rows = self.d.rows("SELECT key, title, steps, notes, url, find FROM guide")[1] if self.d.has("guide") else []
        from .guide import best
        r = best(p.text, rows)
        if not r:
            return self.do_unknown(p)
        self.out["value"] = r[0]
        # A word of weight that this help topic does not know: then it is only the nearest one
        off = [u for u in p.unknown if len(u) > 3 and not re.search(rf"\b{re.escape(u[:-1])}", fold(r[5] + " " + r[1]))] if p.kind == "guide" else []
        if len(off) > 1 or off and topics.closest(p.text):
            return self.do_unknown(p)
        self.link("url", url=r[4], page=True) if r[4] else None
        self.link("help", key=r[0])
        return self.say(self.t("I am not sure what you mean. This help topic comes nearest:", "मुझे पक्का नहीं पता कि आप क्या पूछ रहे हैं। यह मदद सबसे पास की है:") if off else "", f"**{r[1]}**", *[f"{i}. {s}" for i, s in enumerate(r[2].split("\n"), 1)])

    def do_write(self, p):
        out = self.do_guide(p)
        out["text"] = self.t("I can only read the register, not change it. This is how you do it yourself:", "मैं रजिस्टर सिर्फ पढ़ सकता हूँ, बदल नहीं सकता। आप खुद ऐसे करें:") + "\n" + out["text"]
        return out

    def examples(self):
        # Built from the names that are really there, so that every one of them works.
        items = [r[0] for r in self.d.rows("SELECT item FROM sent GROUP BY item ORDER BY COUNT(*) DESC LIMIT 2")[1]] or self.mind.names.kinds.get("item", [])[:2]
        places = [r[0] for r in self.d.rows("SELECT place FROM sent WHERE place <> 'Not recorded' GROUP BY place ORDER BY COUNT(*) DESC LIMIT 1")[1]]
        i = self.name("item", items[0]) if items else ""
        out = [self.t(f"How many {i} are in stock?", f"स्टॉक में कितना {i} है?")] if self.d.has("stock") and i else []
        if places:
            out += [self.t(f"What did {places[0]} get this year?", f"इस साल {self.name('place', places[0])} को क्या मिला?"), self.t("Which place got the most last year?", "पिछले साल सबसे ज्यादा किस जगह गया?")]
        if len(items) > 1:
            out.append(self.t(f"Compare {items[0]} and {items[1]}", f"{i} और {self.name('item', items[1])} की तुलना करो"))
        return out + [self.t("Which goods will run out soon?", "कौन सा सामान जल्दी खत्म होगा?")] if self.info.get("reports") else out

    def do_topic(self, p):
        t = topics.load()[p.extra["topic"]]
        if p.extra.get("all"):
            return topics.run_both(self, p.extra["all"])
        if p.extra.get("more") and t["help"] and self.d.has("guide"):
            r = self.d.rows("SELECT title, steps, notes FROM guide WHERE key = ?", [t["help"]])[1]
            if r:
                self.link("help", key=t["help"])
                return self.say(f"**{r[0][0]}**", *[f"{i}. {s}" for i, s in enumerate(r[0][1].split("\n"), 1)], *[f"- {s}" for s in (r[0][2] or "").split("\n")[:4] if s])
        return topics.run(self, p.extra["topic"])

    def do_suggest(self, p):
        return suggest.run(self, p)

    def do_talk(self, p):
        return self.say(talk.reply(p.extra["say"], p.extra["more"], self.lang, num))

    def do_hello(self, p):
        return self.say(self.t("Hello! Ask me about the register, in English or Hindi. For example:", "नमस्ते! रजिस्टर के बारे में हिंदी या अंग्रेज़ी में पूछें। जैसे:"), *["- " + e for e in self.examples()])

    def do_bot(self, p):
        return self.say(self.t("I answer questions about this register: goods received and given, places, people, stock, prices, single entries, comparisons, what will be needed, and how to use the software. I only read; I never change anything. For example:", "मैं इस रजिस्टर के सवालों के जवाब देता हूँ: आया और दिया सामान, जगहें, लोग, स्टॉक, कीमत, एंट्रियां, तुलना, आगे की जरूरत, और सॉफ्टवेयर कैसे चलाएं। मैं सिर्फ पढ़ता हूँ, कुछ बदलता नहीं। जैसे:"), *["- " + e for e in self.examples()])

    def do_thanks(self, p):
        return self.say(self.t("Happy to help. Ask me anything else about the register.", "खुशी हुई। रजिस्टर के बारे में और कुछ भी पूछें।"))

    def do_unknown(self, p):
        self.out["kind"], self.out["none"] = "unknown", True
        k = topics.closest(p.text)
        if k and not (p.where or p.times or p.order):
            self.out["none"] = False
            topics.run(self, k)
            self.out["text"] = self.t("I am not sure what you mean. Perhaps this helps:", "मुझे पक्का नहीं पता कि आप क्या पूछ रहे हैं। शायद इससे मदद मिले:") + "\n" + self.out["text"]
            return self.out
        also = [topics.load()[k]["ask"][0] for k in topics.near(p.text)] if not self.hi else []
        near = [n for w in p.unknown if len(w) > 3 for n in self.mind.names.near(w, 2)][:4]
        return self.say(self.t("I have no answer to this. I know what is in the register: donations, stock, places, people and prices.", "इसका जवाब मेरे पास नहीं है। मैं रजिस्टर की बातें जानता हूँ: दान, स्टॉक, जगहें, लोग और कीमत।"), "" if self.model else self.t("For general talk and questions about the world outside, the admin can switch on the AI model in Settings.", "आम बातचीत और बाहर की दुनिया के सवालों के लिए एडमिन सेटिंग्स में AI मॉडल चालू कर सकता है।"), self.t("Did you mean: ", "क्या आपका मतलब था: ") + ", ".join(near) + "?" if near else "", self.t("I can explain: ", "") + ", ".join(f'"{" ".join(a)}"' for a in also) + "." if also else "", self.t("For example:", "जैसे:"), *["- " + e for e in self.examples()])


def when_groups():
    return ("month", "year", "day", "quarter", "week")
