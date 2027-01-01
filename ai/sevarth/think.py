"""Turns a question into a plan: what is asked (kind), of what (names), when, counted how and shown by what."""
import re
from dataclasses import asdict, dataclass, field

from . import ahead, check, guide, person, sheet, intent, suggest, talk, topics, when
from .names import ALSO, Names
from .words import canon, fold, tokens

GROUPS = {"place", "item", "category", "department", "supplier", "person", "vehicle", "driver", "user", "district", "month", "year", "day", "quarter", "week"}
GOES_ON = {"total", "list", "rank", "trend", "stock", "count", "missing", "share", "average", "compare", "change", "why", "when", "entries", "biggest", "price", "profile", "outlook", "plan"}
TIME = {"month", "year", "day", "quarter", "week"}
FOLLOW = re.compile(r"^\s*(and|also|only|what about|how about|same|but|then|aur|or|bhi|sirf|bas|और|सिर्फ|बस|फिर|भी)\b", re.I)


@dataclass
class Plan:
    kind: str = "total"
    side: str = "sent"                 # sent or received
    measure: str = "quantity"          # quantity, value, passes
    group: str = None
    split: str = None
    where: dict = field(default_factory=dict)      # kind of name -> names
    times: list = field(default_factory=list)
    order: str = None                  # most, least
    limit: int = None
    than: list = None                  # [">", 500]
    number: str = None                 # a VR number or gate pass
    extra: dict = field(default_factory=dict)
    said: list = field(default_factory=list)       # which parts the question itself named
    unknown: list = field(default_factory=list)
    guesses: list = field(default_factory=list)    # [what was typed, what was taken]
    sure: float = 1.0
    text: str = ""

    def state(self) -> dict:
        d = asdict(self)
        for k in ("said", "unknown", "guesses", "sure", "text"):
            d.pop(k)
        return d


class Mind:
    def __init__(self, data):
        self.data = data
        self.names = Names(data)
        self.words = set(self.names.all) | {w for a in ALSO for w in a.split()}      # never taken for a typing mistake
        self.intent = intent.Classifier()

    def read(self, question: str, state: dict = None) -> Plan:
        if (t := talk.find(question, self.data.today)):
            return Plan(kind="hello", text=question) if t[0] == "hello" else Plan(kind="talk", text=question, extra={"say": t[0], "more": t[1]})
        # "Tell me more" and "yes" go on with the topic just explained: how it is done, step by step
        if state and state["kind"] == "topic" and re.fullmatch(r"\W*(?:yes|yeah|ok|haan|han|ha|ji|sure|more|tell me more|more details?|explain more|go on|and|how|how to use it|how to do it|how do i do it|show me how|aur|aur batao|aur bataiye|kaise|kaise kare|kaise karein|हां|हाँ|जी|और|और बताओ|और बताइए|कैसे|कैसे करें)(?: please)?\W*", fold(question)):
            return Plan(kind="topic", text=question, extra={"topic": state["extra"]["topic"], "more": 1})
        if (k := person.find(fold(question))):
            return Plan(kind="me", text=question, times=when.find(tokens(question), self.data.today)[1], extra={"ask": k, "low": fold(question)})
        # Looked at first: "any mistakes in the entries?" also has the words of a piece of advice
        low_ = fold(question)
        # "Where?" after the check means the place in the sheet
        again = bool(state) and state["kind"] == "check" and len(tokens(question)) < 9 and bool(re.search(sheet.WHERE, low_) or sheet.asked(low_)) and not re.search(r"\b(?:give|donate|upload|replace)\b", low_)
        checking = again or check.wanted(low_)
        # The same for "minimum stock" and "forecast", which are topics too: figures are wanted here
        raw = tokens(question)
        toks, times = when.find(raw, self.data.today)
        toks = self.names.find(toks)
        named_ = {}
        for x in toks:
            if isinstance(x, dict) and "names" in x:
                named_.setdefault(x["kind"], []).extend(x["names"])
        now, old = self.data.today, re.search(r"\b(?:last (?:year|month|week|winter|summer|season|quarter|financial|fy|time|few|two|three|\d|diwali|holi|jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)\w*|did|was|were|pichhl\w*|pichl\w*)\b|पिछल", low_)
        future = any(t["from"] and t["from"] > now for t in times)
        # "In november" can be the coming one; a year that is over cannot
        to_come = future or not old and bool(times) and not any(t["to"] and t["to"] < now and re.search(r"20\d\d|\d\d-\d\d", low_) for t in times) and bool(re.search(ahead.WILL + r"|\btill\b|\bbusiest\b", low_))
        number = next((int(x.replace(",", "")) for x in toks if isinstance(x, str) and re.fullmatch(r"\d[\d,]*", x) and int(x.replace(",", "")) > 1), None)
        # "2000 people", "2000 saris" is a number, not a year
        for k, x in enumerate(toks[:-1]):
            if isinstance(x, dict) and "time" in x and re.fullmatch(r"20\d\d", x["time"]["label"] or "") and (isinstance(toks[k + 1], dict) and toks[k + 1].get("kind") == "item" or isinstance(toks[k + 1], str) and re.match(ahead.PEOPLE, toks[k + 1])) and re.search(r"\b(?:can|if|enough|suppose|agar|need|for|sak\w*|kafi)\b|सक|अगर|काफी|लिए", low_):
                number, times, toks = int(x["time"]["label"]), [t for t in times if t is not x["time"]], toks[:k] + [x["time"]["label"]] + toks[k + 1:]
                break
        what = None if checking or old and not future and not re.search(r"forecast|estimat|predict|anuman|अनुमान", low_) else ahead.find(low_, to_come, named_, number, now)
        # "How much will it cost?", "when will they finish?" after an answer about the time to come: the same goods, the same time
        on = state if state and state["kind"] == "plan" else None
        if on and not what and not checking and len(raw) < 9:
            what = ahead.find(low_, True, {**on["where"], **named_}, number, now) if re.search(r"\b(?:it|them|they|this|that|these|those|cost|budget|buy|order|finish|enough|kharch\w*|paisa|khatam|mangana|kafi|isk[aie]|usk[aie]|ye|yah|inka)\b|खर्च|खत्म|मंगा|काफी|इस", low_) and not old else None
        about = None if checking else ahead.how(low_, on and (on["extra"].get("about") or on["extra"].get("ask")))
        if about:
            what = "how"
        # "And for next 6 months?" asks the same again
        if on and not about and what in (None, "overview", "expect") and future and not named_ and len(raw) < 8 and (FOLLOW.search(question) or not re.search(r"\b(?:will|what|how|forecast)\b", low_)):
            what, low_ = on["extra"].get("ask", "overview"), low_
            again_ = dict(on["where"])
        else:
            again_ = None
        planning = bool(what)
        if not checking and not planning and (t := topics.both(question)):
            return Plan(kind="topic", text=question, extra={"topic": t[0], "all": t})
        named = lambda: any(isinstance(t, dict) and "names" in t for t in self.names.find(tokens(question)))
        if not checking and not planning and (t := topics.find(question, named, self.words)):
            return Plan(kind="topic", text=question, extra={"topic": t})
        words, unknown, full = canon(toks)
        p = Plan(times=times, unknown=unknown, text=question)
        nums = []
        for t in words:
            if isinstance(t, dict) and "names" in t:
                have = p.where.setdefault(t["kind"], [])
                have += [n for n in t["names"] if n not in have]
                t.get("guess") and p.guesses.append([t["said"], ", ".join(t["names"][:3])])
        # "x" is the question with the names and periods left out, in plain words
        plain = lambda ts: [("NAME_" + t["kind"] if "names" in t else "TIME") if isinstance(t, dict) else t for t in ts]
        x = plain(words)
        s = " " + " ".join(x) + " "
        has = lambda *w: any(f" {a} " in s for a in w)
        nums = [int(float(t)) for t in x if re.fullmatch(r"\d+(?:\.\d+)?", t)]
        low = " " + fold(question) + " "

        if checking:
            p.kind, p.group, p.order, p.unknown = "check", None, None, []
            if sheet.asked(low_) or again:
                p.extra["sheet"] = 1
            if again and not p.where:
                p.where = state["where"]
            return p

        # ---------- the time to come: enough, finished, to buy, cost, each month ... ----------
        # "Where could we give next?" is a suggestion, unless the need is asked
        if what and not (what in ("overview", "expect", "place") and suggest.wanted(low, future)):
            p.kind, p.order, p.than, p.limit, p.unknown = "plan", None, None, None, []
            p.extra = {"ask": what, "low": low_, "number": number, **({"about": about} if about else {})}
            if about and on and not p.where:
                p.where, p.times = dict(on["where"]), p.times or on["times"]
            p.where = p.where or again_ or {}
            bare = on and not p.where and not p.times and len(raw) < 5 and not re.search(r"\b(?:what|which|all|every|each|kya kya|sab|list|items?)\b|क्या क्या|सब|कौन", low_)
            if on and (bare or re.search(r"\b(?:it|them|they|this|that|these|those|isk[aie]|usk[aie]|ye|yah|inka)\b|इस|इन", low_)) and not p.where:
                p.where = dict(on["where"])
            if on and not p.times and not ahead.feast(low_, now) and not re.search(r"\bnow\b|abhi|अभी", low_) and len(raw) < 9 and not re.search(r"\b(?:each|every|all|which)\b", low_):
                p.times = on["times"]
            return p

        # ---------- what could be given next ----------
        if suggest.wanted(low, future):
            p.kind = "suggest"
            p.group = "item" if "place" in p.where or not re.search(suggest.PLACE, low) and re.search(suggest.ASK, low) else "place"
            p.unknown = []
            return p

        # ---------- an order to change something ----------
        if re.match(r"\s*(?:please |pls |kindly |can you |could you )?(?:change|update|set|correct|modify|add|remove|cancel|delete|erase|enter|create|make an? (?:new )?(?:entry|item|gate pass))\b(?!s? (?:in|of|from|between|over|since)\b)", low) or re.search(r"\b(?:badal do|badal de|hata do|hata de|mita do|delete kar|cancel kar|jod do|add kar)\b|बदल दो|हटा दो|मिटा दो|जोड़? दो", low):
            p.kind = "write"
            return p

        # ---------- one entry ----------
        if (m := re.search(r"\b([a-z]{1,4}\d{3,4})\s?-\s?(\d+)\b", low)) and not re.search(r"\bt-", m[0]):
            p.kind, p.number = "entry", f"{m[1]}-{m[2]}".upper()
            return p
        if has("gate pass") and nums and not has("last", "most"):
            p.kind, p.number = "entry", nums[0]
            return p

        # ---------- side and measure ----------
        got, sent, recv = has("got"), has("sent"), has("received")
        if has("returned"):
            p.side, p.extra["what"] = "received", "return"
        elif "supplier" in p.where or (has("supplier") and not sent):
            p.side = "received"
        elif recv and not sent:
            # A place or person that "received" got the goods from us; goods that "came" came into the store.
            to_us = not (set(p.where) & {"place", "person", "place_type"}) and not has("place", "person", "district") or re.search(r"\b(from|se|से|bought|purchase\w*|kharid\w*|खरीद\w*)\b", low)
            p.side = "received" if to_us else "sent"
        if has("opening"):
            p.side, p.extra["what"], recv = "received", "opening", True
        if has("direct"):
            p.extra["direct"] = 1
        if has("value") or has("price") and (sent or got) and not has("which"):
            p.measure = "value"
        elif has("gate passes") or has("how many") and has("gate pass") or has("entries") and has("how many"):
            p.measure = "passes"
        moved = sent or recv or got or has("returned")

        # ---------- shown by ----------
        asked = [t for t in x if t in GROUPS]
        order = next((t for t in x if t in ("most", "least")), None)
        p.order = order
        after = {}
        for a, b in zip(x, x[1:]):
            if a in ("which", "what", "each", "list", "all", "who", "how many", "most", "least") and b in GROUPS or a in GROUPS and b == "each":
                after.setdefault(b if b in GROUPS else a, a)
        lead = [g for g in asked if g in after] or [g for g in asked if g in ("person", "place", "supplier", "user") or g in TIME] or asked
        lead.sort(key=lambda g: after.get(g) not in ("which", "what", "who"))
        lead = list(dict.fromkeys(lead + asked))
        # "what did we give to Babina": goods
        if not lead and has("what", "which") and (set(p.where) & {"place", "person", "district", "department", "category", "supplier"} or moved and not p.where):
            lead = ["item"]
        if "place" in p.where and "place" in lead and "which" not in s.split():
            lead = [g for g in lead if g != "place"]
        p.group = lead[0] if lead else None
        p.split = lead[1] if len(lead) > 1 else None
        if p.group and p.split == "item" and not re.search(r"\b(?:item|items|which goods|kaun\w* sa+ma+n)\b|कौन सा सामान", low):
            p.split = None      # "goods" alone names nothing: "which places got goods"
        if p.group == "person" and "supplier" in asked:
            p.group, p.split = "supplier", None
        if re.search(r"\b(?:kahan|kahaan|kaha|where)\b|कहां|कहाँ", low) and "place" in lead:
            p.group, p.split = "place", None
        if re.search(r"\bkitne ka\b|कितने का(?= )", low) and self.data.has("prices"):
            p.measure, p.group, p.split = "value", None, None
        if re.search(r"how many times|how often|kitni ba+r|कितनी बार", low):
            p.measure, p.split = "passes", None
            p.group = p.group if has("which", "each", "most", "least") and p.group != "item" else None
        if p.group in TIME and p.split and p.split not in TIME and "each" in x:
            pass
        if (m := re.search(r"\b(?:top|first|bottom|best|last|recent|latest|aakhri|akhri|आखिरी|पहले|टॉप)\s+(\d{1,3})\b(?!\s*(?:day|week|month|year|quarter|din|mahin|hafte|saal|sal\b|दिन|महीन|हफ्त|साल))|\b(\d{1,3})\s+(?:most|largest|biggest|highest|top|sabse|सबसे|badi|badhi)\b", low)):
            p.limit = int(m[1] or m[2])
        elif (order or has("last")) and nums and nums[0] <= 100 and not times:
            p.limit = nums[0]
        for w, op in (("more than", ">"), ("less than", "<")):
            if has(w) and nums and nums[-1] != p.limit:
                p.than = [op, nums[-1]]

        if re.search(r"\b(?:cheap\w*|sasta|saste|sabse sast\w+)\b|सस्त", low):
            p.order, order = "least", "least"
            p.kind = "price"
        elif re.search(r"\b(?:costliest|expensive|mehnga|mehnge|mahanga|mahange)\b|महंग", low):
            p.order, order = "most", "most"
            p.kind = "price"
        unknown[:] = [u for u in unknown if not re.match(r"cheap|sast|costliest|expensive|mehng|mahang|सस्त|महंग", u)]
        p.said = [n for n, v in (("where", p.where), ("times", times), ("measure", p.measure != "quantity"), ("group", p.group), ("side", sent or recv or got)) if v]

        if not asked and p.group == "item" and not p.where and re.search(r"\bwhat (?:is|was|were|are) (?:the |our )?(?:total )?(?:donations?|donation value|value)\b|(?:largest|biggest|smallest) (?:single )?(?:donation|entry|dispatch|gift|receipt|purchase)\b", low):
            p.group = None
        # "Total goods sent" asks for a number, not for a list of goods
        if p.group == "item" and not p.split and moved and re.search(r"\b(?:total|kul)\b|कुल", low) and not has("which", "what", "list", "each", "all", "most", "least"):
            p.group = None
        # "Who made the most entries?"
        if order and has("entries") and p.group in ("person", "user", None):
            p.group, p.split, p.measure = "user" if p.group else None, None, "passes" if p.group else p.measure
            p.kind = "rank" if p.group else p.kind
        # "Which of Babina and Lalitpur got more?"
        named = [t["kind"] for t in words if isinstance(t, dict) and "names" in t]
        twice = next((k for k in named if named.count(k) > 1), None)

        # ---------- what is asked ----------
        if twice and len(p.where[twice]) <= 6 and not [a for a in asked if a not in (twice, "person")] and re.search(r"\b(?:more|most|less|better|higher|zyada|jyada|jada|kam|or|ya)\b|ज्यादा|कम|या(?= )", low) and not p.than and not (set(asked) & TIME):
            p.group, p.kind = twice, "compare"
        if len(times) == 2 and not p.kind == "compare" and not asked and re.search(r"\b(?:more|less|fewer|zyada|jyada|jada|jyda|adhik|kam|better|behtar)\b|ज्यादा|अधिक|कम|बेहतर", low):
            p.kind, p.group, p.order = "compare", None, None
            order = None
        if p.kind == "compare" or len(times) > 1:
            unknown[:] = [u for u in unknown if u not in ("jyada", "zyada", "jada", "jyda", "adhik", "kam", "ज्यादा", "अधिक", "कम", "more", "less", "fewer")]
        if future and len(times) == 1 and not has("how to"):
            p.kind, p.extra = "plan", {"ask": "overview", "low": low_}      # nothing is entered for the future yet, so it can only be an estimate
            return p
        kind = p.kind if p.kind in ("compare", "rank") else "price" if p.kind == "price" else self._cue(s, has, p, moved, nums, low)
        if kind is None:
            # Only a question without a clear sign needs the classifier, so the others are answered at once.
            guess, sure = self.intent.guess(" " + " ".join(plain(full)) + " ")
            kind, p.sure = (guess, sure) if sure >= .5 else ("total" if set(p.said) - {"times"} or p.said and not unknown else "unknown", sure)
            if kind in ("compare",) and not self._two(p):
                kind = "total"
        if kind == "profile" and not p.where:
            kind = "unknown"
        if unknown and not p.where and not times and not moved and kind in ("total", "list", "rank", "trend", "count", "entries") and not has("entries", "stock", "gate passes"):
            kind = "unknown"        # nothing but the words nobody knows would say what is meant
        if kind == "total" and p.said == ["side"] and len([u for u in unknown if len(u) > 2]) > 0 and not has("how many", "all", "value", "now"):
            kind = "unknown"
        # Two words of weight unknown and no name or date known: a guess would answer something else
        if kind in ("change", "why", "compare", "share", "average", "rank", "total", "list") and not p.where and not times and len([u for u in unknown if len(u) > 3]) > 1:
            kind = "unknown"
        if kind == "count" and p.group not in GROUPS - TIME:
            kind = "total"
        if kind in ("total", "list", "rank", "trend") and not p.said and not order:
            kind = "unknown"
        p.kind = kind
        # "Better than last year?" is about this year, held against the last one
        if kind in ("change", "compare", "why") and len(times) == 1 and not (kind == "compare" and self._two(p)) and times[0]["size"] in ("year", "month") and re.search(r"\b(?:than|against|compared (?:to|with)|se (?:zyada|jyada|kam|behtar))\b|से (?:ज्यादा|कम|बेहतर)|muk\w+|मुकाबले|तुलना में", low):
            now = when.date.fromisoformat(self.data.today)
            this = when.fy(when.fy_of(now)) if times[0]["size"] == "year" else when.month(now.year, now.month)
            if times[0]["to"] < this["from"]:
                p.times, p.kind = [this, times[0]], "compare"

        # ---------- goes on with the question before ----------
        marked = bool(FOLLOW.search(question))
        # Without such a word only a scrap of a question goes on: "last year?", "Babina?", "by month", "in rupees"
        scrap = len(x) <= 3 and not unknown and not moved and not has("stock", "about", "price", "list", "which", "what", "all", "how many", "summary") and p.kind in ("total", "unknown", "trend", "profile", "list") and len(p.said) == 1 or not p.said and order and len(x) <= 2
        if state and state["kind"] == "plan" and (p.said or re.search(r"\d+ (?:months?|mahin)|\d+ महीन", low)) and (marked or len(x) <= 3 and not has("which", "what", "who", "how many", "stock", "price", "list", "entries", "all")) and not re.search(ahead.PAST + r"|कौन|किस|\bkis|\bkaun", low) and not moved and p.kind in ("total", "unknown", "list", "trend", "profile", "count"):
            return self._go_on(p, state, s)
        if state and state["kind"] in GOES_ON and (p.said or order) and (scrap or marked and p.kind in ("total", "unknown", "list", "rank", "trend", "stock", "profile", "missing", "count", "price", "compare")):
            return self._go_on(p, state, s)
        return self._finish(p, s, has)

    # ------------------------------------------------------------------

    @staticmethod
    def _two(p) -> bool:
        return len(p.times) > 1 or any(len(v) > 1 for v in p.where.values()) or len([v for v in p.where.values() if v]) > 1

    def _cue(self, s, has, p, moved, nums, low):
        """Clear signs. What is not clear is left to the classifier."""
        first = s.split()[0] if s.split() else ""
        if re.fullmatch(r"\W*(hi+|hello|hey|namaste|namaskar|नमस्ते|नमस्कार|good (morning|evening|afternoon)|ram ram|राम राम)\W*", low.strip()):
            return "hello"
        if re.fullmatch(r"\W*(thanks?|thank (?:you|u)(?: \w+){0,8}|thanks(?: \w+){0,8}|bahut (?:dhanyavaa?d|shukriya)|ok|okay|good|great|nice|dhanyavaa?d|shukriya|धन्यवाद|शुक्रिया|ठीक है|theek hai|bye)( .{0,12})?\W*", low.strip()):
            return "thanks"
        if re.search(r"\b(who are you|what can you do|what are you|your name|what (?:can|should) i ask|kya kar sakte|kaun ho|tum kaun|aap kaun)\b|कौन हो|क्या कर सकते|क्या पूछ", low):
            return "bot"
        acts = has("enter", "delete", "edit", "print")
        if has("how to") and (acts or not (p.where or p.times) or re.search(r"how (?:do|can|should) (?:i|we|you)|kaise|कैसे", low)) and not re.search(r"how (?:do|did|can) (?:i|we) (?:know|see) how", low):
            return "guide"
        if not p.where and not p.times and re.search(r"kya hota|kya hoti|matlab|meaning|what is an? |what does .* mean|what is the (?:vr|gate)|क्या होता|क्या होती|मतलब", low) and guide.known(low, self.data):
            return "guide"
        if re.search(r"(?:made|entered|did|saved) (?:a |an |some )?(?:wrong|mistake|incorrect)|(?:galti|galat entry|galat) ho ga|गलती हो|गलत एंट्री हो", low):
            return "guide"
        if re.search(r"costlier|(?:price|rate|daam|dam|keemat)s? (?:\w+ ){0,2}(?:increas|rose|rise|changed?|badh|badal|went up|gone up)|(?:कीमत|दाम|रेट)\S* (?:\S+ )?(?:बढ|बदल)|मह[ंग]+ा? हुआ", low):
            p.extra["moved"], p.side = "price", "sent"
            p.unknown[:] = [u for u in p.unknown if u != "costlier"]
            return "price"
        if first in ("enter", "delete", "edit") or (has("delete") and not has("how many", "which")):
            return "write"
        if has("why"):
            return "why"
        if has("unusual"):
            return "unusual"
        if has("draft"):
            return "drafts"
        if has("pending") and not has("need"):
            return "delivery"
        if re.search(r"\b(came in|come in|received|aaya|aya|आया)\b.*\b(went out|gone out|go out|given|sent|gaya|diya|गया|दिया)\b|\b(?:in and out|in out|inward and outward|aaya gaya)\b", low) and not p.group and not has("compare", "never", "percent"):
            return "flow"
        if re.search(r"\bboth\b|\bdono[ne]*\b|दोनों", low) and p.group in ("place", "item", "person") and any(len(v) > 1 for v in p.where.values()):
            p.extra["both"] = 1
            return "list"
        if p.group == "supplier" and not p.order and not has("never", "percent", "average"):
            return "count" if not p.where and not p.times else "list"
        if has("together") and not has("percent", "how many", "total") and not (moved and "place" in p.where):
            return "together"
        if "item" in p.where and not p.group and (re.search(r"\b(?:one|1|single|per|ek)\b.*\b(?:worth|cost|value|price|kitne k[aie])\b", low) or re.search(r"kitne k[aie] (?:hai|h|aat[aie]|milt[aie])|कितने क[ाीे] (?:है|आत|मिलत)", low)):
            p.measure = "quantity"
            return "price"
        if set(p.where) & {"item", "category"} and not moved and not p.times and not has("runout", "need") and re.search(r"\b(?:do|does) we (?:still )?(?:have|own|keep)\b|\bis there (?:any|some)\b|\bare there (?:any|some)\b", low):
            return "stock"
        if re.search(r"\bwhat (?:did|does|do|is|was) .*\bcosts?\b", low) and "item" in p.where and not re.search(r"\b(all|total|together)\b", low):
            p.measure = "quantity"
            return "price"
        if has("price") and has("stock") and not has("each", "list", "which"):
            p.measure, p.extra["worth"] = "value", 1
            return "stock"
        if has("price") and not moved and p.measure != "value":
            return "price"
        if has("runout", "need", "forecast") and not (moved and p.times) and not (p.times and all(t["to"] and t["to"] < self.data.today for t in p.times) and re.search(r"\b(?:was|were|did)\b", low)) and not has("empty"):
            return "outlook"
        if has("stock", "empty", "low") and not (moved and not has("now", "stock")):
            if p.measure == "value":
                p.extra["worth"] = 1
            if has("empty") or has("low") or has("least") and False:
                p.extra["low"] = 1
            return "stock"
        if p.times and not moved and p.measure == "quantity" and not p.group and re.search(r"were there|was there|did we have|on hand|end of|ke ant|\b(?:tha|thi|the) *$|(?:थे|था|थी) *$|के अंत", low):
            return "stock"
        if has("percent"):
            return "share"
        if has("average"):
            return "average"
        if has("never") and not p.group and not p.where and moved | bool(p.times):
            p.group = "place"
        if has("never") and (p.group or p.where):
            return "missing"
        if has("change") and not has("last entries"):
            return "change"
        if has("sent") and has("received") and p.where and set(p.where) <= {"item", "category", "department"} and not p.group and not has("percent", "average"):
            return "flow"
        if has("compare") and p.group and p.group not in TIME and not self._two(p):
            return "list"
        if len(p.times) == 1 and p.times[0]["from"] == p.times[0]["to"] and not moved and not p.group and not p.where and p.measure == "quantity" and not has("stock", "how many"):
            return "entries"
        if p.group == "person" and p.where and not p.order and not has("how many"):
            return "list"
        if has("compare") and self._two(p):
            return "compare"
        if has("compare") or (len(p.times) == 2 and not p.group):
            return "compare" if self._two(p) else "change"
        if has("when", "day") and p.order:
            p.group = "day" if p.group not in TIME else p.group
            return "rank"
        if (has("last") or re.search(r"\bsince\b|\bago\b|ho ga[ye]|हो ग|पहले|pehle", low)) and re.search(r"how long|how many days|kitne din|कितने दिन", low):
            p.extra["end"] = "last"
            p.unknown[:] = [u for u in p.unknown if u not in ("how", "long")]
            return "when"
        if has("began"):
            p.extra["end"] = "first"
            return "when"
        if has("when") or has("last", "first") and has("day") and "each" not in s:
            p.extra["end"] = "first" if has("first") else "last"
            return "when"
        if has("last") and not has("TIME") and not p.order and (has("entries", "sent", "received", "got", "gate pass", "gate passes") or p.limit):
            return "entries"
        if has("entries") and not has("how many", "summary") and not p.measure == "passes":
            return "entries"
        if p.order and (has("single") or has("gate pass", "gate passes") and not p.group and p.measure != "passes" or not p.group and re.search(r"(largest|biggest|smallest|highest|lowest|sabse (?:bad|chh?ot)[aie]|सबसे (?:बड|छोट)\S*) (?:\S+ )?(?:donation|dan|daan|entry|entri|dispatch|gift|receipt|purchase|दान|एंट्री)", low)):
            return "biggest"
        if p.than:
            p.group = p.group or "place"
            return "rank"
        if p.order and p.group:
            return "rank"
        if p.order and not p.group:
            p.group = "item" if set(p.where) & {"place", "person", "district"} else ("place" if set(p.where) & {"item", "category"} else "item")
            return "rank"
        if has("summary") and not p.where:
            return "summary"
        if has("about", "summary") and p.where and not moved:
            return "profile"
        if has("trend") or p.group in TIME:
            if p.group not in TIME:
                p.split = None if p.group is None else p.split
                p.group = "year" if has("year") or not p.times or (p.times[0]["size"] == "span" and not p.times[0]["from"]) else "month"
            return "trend"
        if has("how many") and p.group and p.group not in TIME:
            nxt = s.split("how many ", 1)[1].split()[:1] if "how many " in s else []
            words = s.split()
            i = words.index("many") if "many" in words else 0
            follow = words[i + 1] if i + 1 < len(words) else ""
            # "how much goods" asks for pieces, "how many items" for kinds
            if p.group == "item" and follow != "item" or p.group == "item" and re.search(r"how much|kitna (?:sa+ma+n|ma+l)|कितना (?:सामान|माल)", low):
                return "total"
            if has("each"):
                return "list"
            return "count" if follow in GROUPS or not moved and p.measure == "quantity" else "list"
        if p.group and (moved or has("which", "list", "each", "all", "what")):
            return "list" if moved or re.search(r"\b(by|quantity|pieces|total|per|wise)\b", low) or p.where or p.times or has("each") or p.measure != "quantity" else "count"
        if moved or p.measure != "quantity":
            return "total"
        return None

    def _go_on(self, p, state, s):
        """"And coat?", "last year?", "by month": the question before, with one part changed."""
        n = Plan(**{**state, "where": dict(state["where"]), "extra": dict(state["extra"])})
        if n.kind == "plan":
            p.group = p.order = None
            said = fold(p.text)
            if p.times or re.search(r"\d+ (?:months?|mahin)|\d+ महीन", said):
                n.extra["low"], n.times = said, []
        n.text, n.unknown, n.guesses, n.said, n.sure = p.text, p.unknown, p.guesses, p.said + ["before"], 1.0
        goods = {"item", "category", "department"}
        if p.where:
            if set(p.where) & goods:
                n.where = {k: v for k, v in n.where.items() if k not in goods}
            n.where.update(p.where)
            # A name takes the place of the list it is from: "which items?" then "and Babina?"
            if n.group in p.where and n.kind in ("list", "rank"):
                n.kind = "total" if len(p.where[n.group]) == 1 else n.kind
        if p.times:
            n.times = p.times
        if "measure" in p.said:
            n.measure = p.measure
        if "side" in p.said and p.side != n.side:
            n.side = p.side
        if p.group:
            n.group, n.split = p.group, p.split
            n.kind = "trend" if p.group in TIME else ("rank" if p.order else "list")
        if p.order:
            n.order, n.kind = p.order, "rank"
            n.group = n.group or "place"
            n.limit = p.limit
        if p.kind == "stock" and "stock" in s:
            n.kind = "stock"
        return n

    def _finish(self, p, s, has):
        words = s.split()
        if p.kind == "count" and p.group in ("item", "place", "person", "supplier", "category", "department", "vehicle", "driver", "user", "district"):
            p.extra["moved"] = int(has("sent", "received", "got", "returned") or bool(p.times) or bool(set(p.where) - {p.group}))
        # Several goods or places named: each one is shown, with the sum below
        if p.kind == "total":
            many = [k for k in ("item", "place", "person", "supplier", "category") if len(p.where.get(k, [])) > 1]
            p.group = p.group or (many[0] if many else None)
            if len(p.times) > 1 and not p.group:
                p.kind = "compare"
        if p.kind == "list" and p.group == "item" and p.where.get("item") and set(p.where) == {"item"} and not has("which"):
            p.group, p.kind = None, "total"
        if p.kind in ("list", "rank") and p.split in TIME and p.group not in TIME:
            p.kind = "list"
        if p.kind == "rank" and not p.order:
            p.order = "most"
        if p.kind == "trend" and p.group not in TIME:
            p.group = "year"
        # "Which month most?" is a ranking of months
        if p.kind == "trend" and p.order:
            p.kind = "rank"
        return p
