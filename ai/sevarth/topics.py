"""Explains the parts of the system and gives practical advice, from ai/topics.txt, with live figures where they help."""
import os
import random
import re
from functools import lru_cache

from . import offer, when
from .words import PHRASES, alike, canon, fold, tokens

FILE = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "topics.txt")
# What makes a sentence ask for an explanation
FRAME = (r"what makes|better|\bvs\b|behtar|बेहतर|compared|instead|advantage|(?:is|are) about\b|reliable|kaun (?:hai|hote|hota)|लिखा|what can\b|what(?: is|'?s| are| does| do)\b|whats\b|meaning|\bmeans?\b|explain|describe|overview|introduc|tell (?:me |us )?(?:more |something )?about|\babout\b|information|how (?:does|do|is|are) .*(?:work|used|made|calculated)|purpose|\buse of\b|how .*\b(?:works?|help|helps|handled|managed|kept)\b|when (?:do|should) (?:i|we) use|is there|\bantar\b|\bfark\b|istemal|अंतर|फर्क|इस्तेमाल|why (?:do|should|is|are|use|we)|difference|important|help me (?:with|understand)|understand|teach|\bknow about"
         r"|kya (?:hai|hota|hoti|hote|h\b|kaam|karta|dikhata)|ke ba+re|samjha|matlab|kaise kaam|kis ?liye|kyon|kyun|jankari|jaankari"
         r"|क्या (?:है|हैं|होता|होती|होते|काम|करता|दिखाता)|के बारे|समझा|मतलब|कैसे काम|किस लिए|किसलिए|क्यों|जानकारी|परिचय")
ADVICE = r"important|precaution|taiyari|prepare|bacha(?:y|n|e\b)|तैयारी|बचाए|बचाने|what to do|kya kar(?:e|en|ein|na|u|un)?\b|क्या कर|how (?:to|can|do|should|much)|\btips?\b|advice|advise|best way|guideline|ideas?\b|suggest|checklist|steps|plan|help me|what should|should (?:i|we)|kaise|sala+h|sujhav|upay|tarika|कैसे|सलाह|सुझाव|तरीका|उपाय|योजना"
# Words of the frame and words that name nothing; they may be left over
SMALL = set(fold("""what whats is are was does do did the a an of in on for to and or me us we i you your our my it this that here there please pls can could would should will be tell more something about explain describe overview introduction introduce information meaning
mean means how work works working used use uses made purpose why difference understand teach know give show module feature section part page option menu concept basic basics briefly detail details short simple words tips tip advice advise best way ways guideline guidelines idea ideas
suggest some good checklist steps plan help with from so if on makes make than over meant reliable लिखा hote kaun old handled helps इस्तेमाल istemal कब kab mera mere meri मेरा box things giving needed happens happen uske uska na ho aap tum ap don t which calculated calculate important importance sunao suna banaye banaen बनाएं बनाये सुनाओ when at by as need needs keep properly safely correctly better any all ok hi hello
kya hai hain hota hoti hote h kaam karta karti karte dikhata ke ki ka ko se mein me main ba re bare baare batao bataiye bata samjhao samjhaiye samjha matlab kaise kis liye kisliye kyon kyun jankari jaankari do dijiye dein mujhe hame hamen yeh ye yah aur par karna kare karen karein kiya jata jati chahiye hum tarika tarike salah sujhav
क्या है हैं होता होती होते काम करता करती करते दिखाता के की का को से में मे बारे बताओ बताइए बताएं समझाओ समझाइए समझाएं मतलब कैसे किस लिए किसलिए क्यों जानकारी दो दीजिए दें मुझे हमें यह ये और पर करना करे करें किया जाता जाती चाहिए हम तरीका तरीके सलाह सुझाव परिचय कुछ लिए""").split())
# These say that a figure or an entry is asked for, not an explanation
TIME = r"\d{4}|how many|\bkitn|कितन|\b(?:last|next|coming|this|since|pichhl\w*|pichl\w*|agl[aei]|is) (?:winter|summer|month|year|week|quarter|saal|sal|mahin\w*|hafte|sardi)|पिछल|अगल|इस (?:साल|महीने|सर्दी)"
FIGURE = r"\d|kya kya|क्या क्या|how (?:much|many)|\bkitn|कितन|\b(?:last|latest|this|next|top|most|least|highest|lowest|total|compare|between|since|low|by|wise|worth|left|available|total|today|yesterday|pending|never|in stock|now|current)\b|पिछल|इस साल|सबसे|कुल|बचा|\b(?:pichhl\w*|pichl\w*|is saal|sabse|kul|bach[aei]|abhi)\b"


@lru_cache(1)
def load() -> dict:
    out, t = {}, None
    for line in open(FILE, encoding="utf-8-sig"):
        line = line.rstrip()
        if line.startswith("== "):
            key, *more = line[3:].split()
            t = out[key] = {"ask": [], "en": [], "hi": [], "next": None, "pick": False, "advice": "advice" in more, "talk": "talk" in more, "loose": "loose" in more, **{k: next((m.split(":", 1)[1] for m in more if m.startswith(k + ":")), None) for k in ("live", "help")}}
        elif t and ":" in line and not line.startswith("#"):
            k, v = line.split(":", 1)
            k, v = k.strip(), v.strip()
            if k == "ask":
                t["ask"] += [w for w in (tokens(a) for a in v.split(";")) if w]
            elif k in ("en", "hi"):
                t[k].append(v)
            elif k == "next":
                t["next"] = [x.strip() for x in v.split("|")]
            elif k == "pick":
                t["pick"] = True
    return out


def same(a: str, b: str) -> bool:
    """One word in another form or with a typing mistake."""
    if a == b:
        return True
    if {a, b} == {"new", "news"}:
        return False
    if min(len(a), len(b)) < 4:
        return a in (b + "s", b + "es") or b in (a + "s", a + "es")
    return (a.startswith(b) or b.startswith(a)) and abs(len(a) - len(b)) <= (3 if min(len(a), len(b)) > 4 else 2) or min(len(a), len(b)) > 5 and a.isascii() and a[0] == b[0] and alike(a, b) >= 88


def both(question: str) -> list:
    """"Difference between stock and opening stock": two topics in one question."""
    low = fold(question)
    if not re.search(FRAME, low) or re.search(FIGURE, low.replace("between", "")):
        return []
    parts = [x for x in re.split(r"\band\b|\baur\b|\bvs\b|\bor\b|और|,", re.sub(r"\b(?:between|difference|antar|fark)\b|अंतर|फर्क", " ", low)) if [w for w in tokens(x) if w not in SMALL]]
    got = [find("what is " + x) for x in parts]
    return list(dict.fromkeys(got)) if 2 <= len(got) <= 3 and all(got) and len(set(got)) > 1 else []


@lru_cache(1)
def _words() -> set:
    return {w for t in load().values() for a in t["ask"] for w in a if len(w) > 3}


def _mend(w: str) -> str:
    """A word nobody knows is taken for the word of a topic that it nearly is: "seet" for "sheet"."""
    if len(w) < 4 or w in SMALL or w in _words() or (w,) in PHRASES or not w.isascii() or w.isdigit():
        return w
    near_ = max((x for x in _words() if x[0] == w[0] and abs(len(x) - len(w)) < 3), key=lambda x: alike(w, x), default=None)
    return near_ if near_ and alike(w, near_) >= 85 else w


def find(question: str, named=lambda: False, names=()):
    """The topic a question wants explained, or None. Every word of a topic's name must be there, and nothing else of weight."""
    low = " " + fold(question) + " "
    have = [w if w in names else _mend(w) for w in tokens(question) if w]
    if not have or len(have) > 24:
        return None
    # A new file on top of the data that is there, in whatever words
    if (re.search(r"upload|import|\b(?:sheets?|file|excel|workbook)\b|अपलोड|इंपोर्ट|शीट|फाइल|एक्सेल", low) and re.search(r"replac|overwrit|overrid|\bagain\b|\btwice\b|second time|old data|existing|already|dobara|dubara|purana|purane|badal|mit ja|hat ja|jud|\badd(?:ed)? or\b|update .*data|data .*update|दोबारा|दुबारा|पुरान|बदल|मिट|हट|जुड़?", low)
            or re.search(r"(?:upload|import|अपलोड|इंपोर्ट)\w* .*(?:\bnew\b|another|\bnay[aie]\b|नई|नया)", low) and not re.search(r"how (?:to|do)|kaise|कैसे", low)) and not re.search(r"mis+\s?-?mat?ch|why|better", low):
        return "reimport"
    # Sevarth held against the Excel sheet, in whatever words
    if re.search(r"\b(?:excel|exel|exce+l|spread ?sheet|old (?:sheet|register)|paper register)\b|एक्सेल", low) and re.search(r"\bwhy\b|better|\bthan\b|\bvs\b|differen|instead|cannot|can ?not|can'?t|\bleave\b|\bstop\b|easier|special|wrong with|compare|advantage|benefit|replace|switch|\bover\b|kyon|kyun|kyu\b|behtar|acch?a|achha|f[ae]r[kq]\b|antar|chh?od|क्यों|बेहतर|अच्छा|फर्क|अंतर|छोड़?|फायदा", low) and not re.search(r"import|export|download|upload|paste|\bopen\b|error|how (?:to|do)\b", low):
        return "benefit"
    frame, advice = bool(re.search(FRAME, low)), bool(re.search(ADVICE, low))
    bare = len(have) <= 4
    best, top = None, (0, 0)
    for key, t in load().items():
        if t["talk"]:
            pass
        elif t["advice"]:
            if not (frame or advice or bare) or re.search(TIME, low):
                continue
        elif not frame or re.search(FIGURE, low):
            continue
        for name in t["ask"]:
            if len(name) <= top[0] - 1:
                continue
            hit = set()
            for n in name:
                i = next((i for i, w in enumerate(have) if i not in hit and same(w, n)), None)
                if i is None:
                    break
                hit.add(i)
            else:
                left = [w for i, w in enumerate(have) if i not in hit and w not in SMALL]
                # A long name of a piece of advice may stand in a longer sentence
                if len(left) > (2 if t["loose"] or t["advice"] and len(name) > 1 else 0):
                    continue
                score = (len(name), -len(left))
                if score > top:
                    best, top = key, score
    return best or loose(low, have, frame, advice, named)


# A question with one of these plain words wants a figure, when the word is no part of the topic's name
DATA = {"which", "who", "most", "least", "how many", "each", "compare", "change", "percent", "average", "never", "when", "list", "sent", "received", "got", "place", "item", "person", "supplier", "category", "department", "value", "price", "stock", "gate pass", "gate passes", "entries",
        "last", "first", "trend", "unusual", "together", "pending", "empty", "low", "summary", "returned", "month", "year", "day", "more than", "less than", "runout", "need", "vehicle", "driver"}
# Strong signs that the meaning is asked, so that even an everyday word such as "stock" is a topic
MEANS = r"mean|reliable|kaun hote|explain|understand|describe|purpose|(?:what|which) reports|what exactly|how .* works?\b|handled|what happens|used for|use of|why (?:is|are|do|should)|needed|calculated|kaise kaam|matlab|samjha|kyon|kyun|kyu\b|jaruri|zaruri|kis kaam|what (?:is|are) (?:a|an|the|our)?|मतलब|समझा|क्यों|जरूरी|किस काम"


def loose(low: str, have: list, frame: bool, advice: bool, named):
    """The same with other words around the name, as long as none of them asks for a figure. named() tells whether the
    question has a name of the register in it: "price of sari" is a question for the register."""
    low = re.sub(r"what happens (?:when|if)", "explain", re.sub(r"how many days before", "how to", low))
    have = [w for w in have if w != "available"]
    have = [w for w in have if w not in ("when", "days", "many")] if "explain" in low or "how to" in low else have
    if re.search(TIME, low) or re.search(r"\b(?:did|was|were|has|have got|gave|went)\b|\d{3}", low):
        return None
    means = bool(re.search(MEANS, low))
    best, top, name_in = None, (0, 0, 0), None
    for key, t in load().items():
        if t["talk"]:
            continue
        if t["advice"]:
            if not (advice or means) or re.search(r"\bwhere\b|\bkaha+n?\b|कहां", low):
                continue
        elif not (frame or means) or re.search(FIGURE, re.sub(r"(?<=mean )by|available|\bin this\b|\bthis (?:system|software|app|register)\b|\bis the current\b", " ", low)):
            continue
        for name in t["ask"]:
            hit = set()
            for n in name:
                i = next((i for i, w in enumerate(have) if i not in hit and same(w, n)), None)
                if i is None:
                    break
                hit.add(i)
            else:
                plain = len(name) == 1 and (name[0],) in PHRASES
                if plain and not means and not t["advice"]:
                    continue
                left = [w for i, w in enumerate(have) if i not in hit and w not in SMALL]
                asks = [c for w in left for c in canon([w])[0] if c in DATA]
                if asks and not t["advice"] or len(left) > (5 if t["advice"] else 3):
                    continue
                if not t["advice"]:
                    name_in = named() if name_in is None else name_in
                    if name_in:
                        continue
                score = (len(name), not plain, -len(left))
                if score > top:
                    best, top = key, score
    return best


@lru_cache(1)
def _space():
    from sklearn.feature_extraction.text import TfidfVectorizer
    keys, text = [], []
    for k, t in load().items():
        ways = ". ".join(" ".join(a) for a in t["ask"])
        # The names count more than the explanation, and each language is a text of its own
        for s in (ways, ways + ". " + fold(" ".join(t["en"])), ways + ". " + fold(" ".join(t["hi"]))):
            keys.append(k)
            text.append(s)
    v = TfidfVectorizer(analyzer=_grams, sublinear_tf=True)
    return keys, v, v.fit_transform(text)


def _grams(s: str) -> list:
    out = []
    for w in tokens(s):
        if w not in SMALL and len(w) > 2:
            out += [w] * 2 + [f"{w}"[:5]] + [f" {w} "[i:i + 4] for i in range(len(w) - 1)]
    return out


def closest(question: str, least: float = .22):
    """The topic most like a question that nothing else could answer, or None. Only a guess, and said to be one."""
    try:
        keys, v, m = _space()
        s = (m @ v.transform([question]).T).toarray().ravel()
    except (ImportError, ValueError):
        return None
    i = int(s.argmax())
    # Letters alone are not enough ("rice" is in "price"): one whole word has to be the same
    have = {w.rstrip("s") for w in tokens(question) if len(w) > 3 and w not in SMALL and w != "data"}
    names = {w.rstrip("s") for a in load()[keys[i]]["ask"] for w in a}
    return keys[i] if s[i] >= least and have & names else None


def near(question: str, most: int = 3) -> list:
    """Topics that share a word with a question nobody could answer."""
    have = [w for w in tokens(question) if len(w) > 3 and w not in SMALL]
    return [k for k, t in load().items() if not t["advice"] and not t["talk"] and any(same(w, n) for w in have for a in t["ask"] for n in a if n not in SMALL and len(n) > 3)][:most]


def live(me, key: str):
    """One line of figures for a topic, and nothing that this user may not see."""
    d, cash = me.d, bool(me.info.get("values"))
    fy = when.fy(when.fy_of(when.date.fromisoformat(d.today)))
    one = lambda sql, *a: d.one(sql, a) or 0
    n = lambda x: me.f(x, _Count(), False)
    try:
        if key in ("system", "sent"):
            q, docs, places = d.rows("SELECT SUM(quantity), COUNT(DISTINCT id), COUNT(DISTINCT CASE WHEN place <> 'Not recorded' THEN place END) FROM sent WHERE fy = ?", [fy["label"]])[1][0]
            v = one("SELECT SUM(value) FROM sent WHERE fy = ?", fy["label"]) if cash else 0
            return docs and me.t(f"This financial year so far: **{n(q)}** given on {n(docs)} gate passes to {n(places)} place{'s' * (places != 1)}" + (f", worth Rs. {n(round(v))}." if v else "."), f"इस वित्तीय वर्ष में अब तक: {n(docs)} गेट पास पर {n(places)} जगहों को **{n(q)}** दिया" + (f", मूल्य रु. {n(round(v))}।" if v else "।"))
        if key == "received":
            q = one("SELECT SUM(quantity) FROM received WHERE kind = 'purchase' AND fy = ?", fy["label"])
            return me.t(f"This financial year so far: **{n(q)}** came in.", f"इस वित्तीय वर्ष में अब तक **{n(q)}** आया।")
        if key == "returned":
            return me.t(f"So far **{n(one('SELECT SUM(quantity) FROM received WHERE kind = ?', 'return'))}** came back.", f"अब तक **{n(one('SELECT SUM(quantity) FROM received WHERE kind = ?', 'return'))}** वापस आया।")
        if key == "stock":
            if not d.has("stock"):
                return None
            rows = d.rows("SELECT item, in_stock FROM stock WHERE active = 1 ORDER BY in_stock DESC")[1]
            out = [r for r in rows if r[1] <= 0]
            return me.t(f"Now: **{n(sum(max(0, r[1]) for r in rows))}** in all, {len(rows)} items, {len(out)} of them empty. Most: " + ", ".join(f"{r[0]} ({n(r[1])})" for r in rows[:3]) + ".", f"अभी: कुल **{n(sum(max(0, r[1]) for r in rows))}**, {len(rows)} सामान, जिनमें {len(out)} खत्म। सबसे ज्यादा: " + ", ".join(f"{me.name('item', r[0])} ({n(r[1])})" for r in rows[:3]) + "।")
        if key in ("gatepass", "vr", "direct", "draft", "dispatch"):
            if key == "gatepass":
                r = d.rows("SELECT vr, gate_pass, date, place FROM sent WHERE gate_pass IS NOT NULL ORDER BY date DESC, id DESC LIMIT 1")[1]
                return r and me.t(f"The newest is gate pass **{r[0][1]}** of {me.day(r[0][2])} for {r[0][3] or 'an unknown place'}.", f"सबसे नया गेट पास **{r[0][1]}** है, {me.day(r[0][2])}, {me.name('place', r[0][3])}।")
            if key == "vr":
                r = d.rows("SELECT vr, item, date FROM sent WHERE vr IS NOT NULL ORDER BY date DESC, id DESC LIMIT 1")[1]
                return r and me.t(f"For example **{r[0][0]}**: {r[0][1]}, sent on {me.day(r[0][2])}.", f"जैसे **{r[0][0]}**: {me.name('item', r[0][1])}, {me.day(r[0][2])} को भेजा।")
            if key == "direct":
                c, q = d.rows("SELECT COUNT(DISTINCT id), SUM(quantity) FROM sent WHERE direct = 1")[1][0]
                return me.t(f"So far there are **{n(c)}** direct donations with {n(q or 0)} in all.", f"अब तक **{n(c)}** सीधे दान हुए, कुल {n(q or 0)}।")
            if key == "draft":
                return me.t(f"Now there are **{n(one('SELECT COUNT(DISTINCT id) FROM drafts'))}** unfinished entries.", f"अभी **{n(one('SELECT COUNT(DISTINCT id) FROM drafts'))}** एंट्रियां अधूरी हैं।") if d.has("drafts") else None
            c = dict(d.rows("SELECT delivery, COUNT(DISTINCT id) FROM sent WHERE delivery IS NOT NULL GROUP BY delivery")[1])
            return me.t(f"Now: **{n(c.get('pending', 0))}** gate passes wait in the store, {n(c.get('dispatched', 0))} are on the way, {n(c.get('delivered', 0))} are delivered.", f"अभी: **{n(c.get('pending', 0))}** गेट पास स्टोर में हैं, {n(c.get('dispatched', 0))} रास्ते में, {n(c.get('delivered', 0))} पहुंच गए।")
        if key in ("department", "category", "item", "place", "supplier"):
            names = [r for r in d.list("SELECT name FROM names WHERE kind = ? AND active = 1", [key]) if r != "Not recorded"]
            shown = ", ".join(me.name(key, x) for x in names[:8])
            return names and me.t(f"There are **{len(names)}**: {shown}" + (f" and {len(names) - 8} more." if len(names) > 8 else "."), f"कुल **{len(names)}**: {shown}" + (f" और {len(names) - 8} और।" if len(names) > 8 else "।"))
        if key == "price" and d.has("prices"):
            return me.t(f"**{n(one('SELECT COUNT(DISTINCT item) FROM prices WHERE to_date IS NULL'))}** items have a price today.", f"आज **{n(one('SELECT COUNT(DISTINCT item) FROM prices WHERE to_date IS NULL'))}** सामान की कीमत भरी है।")
        if key == "value" and cash:
            return me.t(f"This financial year so far: **Rs. {n(round(one('SELECT SUM(value) FROM sent WHERE fy = ?', fy['label'])))}**.", f"इस वित्तीय वर्ष में अब तक: **रु. {n(round(one('SELECT SUM(value) FROM sent WHERE fy = ?', fy['label'])))}**।")
        if key == "findings":
            r = d.rows("SELECT text, more FROM findings")[1] if d.has("findings") else []
            x = random.choice(r) if r else None
            return " ".join(filter(None, x)) if x else live(me, "sent")
        if key == "fy":
            return me.t(f"Now it is **{fy['label']}**.", f"अभी **{fy['label']}** चल रहा है।")
    except Exception:       # a figure that cannot be had must not cost the explanation
        return None
    return None


class _Count:
    measure, side = "quantity", "sent"


def run_both(me, keys: list) -> dict:
    """The first sentence of each, one below the other."""
    out = []
    for k in keys:
        t = load()[k]
        out += [(t["hi" if me.hi and t["hi"] else "en"] or [""])[0], live(me, t["live"]) if t["live"] else None]
        t["help"] and me.link("help", key=t["help"])
    me.out["topic"] = keys[0]
    return me.say(*out)


def run(me, key: str) -> dict:
    t = load()[key]
    me.out["topic"] = key
    text = list(t["hi" if me.hi and t["hi"] else "en"])
    if t["pick"]:
        return me.say(random.choice(text))
    fig = live(me, t["live"]) if t["live"] else None
    if t["next"]:
        offer.give(me, [me.t(t["next"][0], t["next"][-1])])
    if t["help"]:
        me.link("help", key=t["help"])
    elif key in ("outside", "helpme", "chat", "cando", "name", "interesting"):
        offer.give(me)
    # The figures come right after the explanation, before the next question
    return me.say(*(text + [fig or ""]))
