"""Finds the goods, places, parties and people of the register in a question, also with typing mistakes."""
import re

from .words import PHRASES, alike, fold, tokens

# Everyday words for goods, in the letters people type. The right side is looked for in the names of the register.
ALSO = {
    "saree": "sari", "sarees": "sari", "saaree": "sari", "sadi": "sari", "saadi": "sari", "saadiyan": "sari", "sadiyan": "sari", "sadiya": "sari", "saari": "sari", "sariyan": "sari", "साडियां": "साडी", "साडीयां": "साडी", "साडियों": "साडी",
    "kambal": "blanket", "kambals": "blanket", "kambalon": "blanket", "कंबल": "blanket", "कम्बल": "blanket", "कंबलों": "blanket", "rug": "blanket",
    "kurta": "suit", "suits": "suit", "ladies suits": "ladies suit", "swetar": "sweater", "sweater": "woolen", "sweaters": "woolen", "jersey": "woolen", "oonी": "woolen", "ooni": "woolen", "uni": "woolen", "wool": "woolen", "woollen": "woolen", "woolens": "woolen", "woollens": "woolen", "ऊनी": "woolen", "garam kapde": "woolen clothes", "garam kapda": "woolen clothes", "गर्म कपडे": "woolen clothes", "winter clothes": "woolen clothes", "warm clothes": "woolen clothes",
    "pants": "pant", "pant shirt": "pant & shirt", "pant shirts": "pant & shirt", "shirts": "shirt", "paint shirt": "pant & shirt", "kids clothes": "children clothes", "kids": "children", "child": "children", "bachon": "children", "bachho": "children", "bachcho": "children", "बच्चों": "children", **{f"{b} ke {k}": "children clothes" for b in ("bachon", "bacchon", "bachchon", "bachcho", "baccho") for k in ("kapde", "kapdey", "kapade")}, "bacchon": "children", "bachchon": "children", "बच्चों के कपडे": "children clothes",
    "copy": "note book", "copies": "note book", "notebook": "note book", "notebooks": "note book", "note books": "note book", "kaapi": "note book", "कॉपी": "note book", "कॉपियां": "note book", "नोटबुक": "note book",
    "tshirt": "t-shirt", "tshirts": "t-shirt", "t shirt": "t-shirt", "t shirts": "t-shirt", "tee shirt": "t-shirt", "tee shirts": "t-shirt", "tee-shirt": "t-shirt", "tea shirt": "t-shirt", "टीशर्ट": "t-shirt", "टी शर्ट": "t-shirt",
    "gangajal": "ganga jal", "ganga jaal": "ganga jal", "गंगाजल": "ganga jal", "masks": "mask", "maask": "mask", "मास्क": "mask", "coats": "coat", "kot": "coat", "कोट": "coat", "shawls": "shawl", "shaal": "shawl", "shal": "shawl", "शॉल": "shawl", "शाल": "shawl",
    "pad": "sanitary napkin", "pads": "sanitary napkin", "sanitary pads": "sanitary napkin", "napkins": "napkin", "tile": "tiles", "kadha": "kwath", "kaadha": "kwath", "काढा": "kwath", "jhola": "bag", "thaila": "bag", "thaile": "bag", "थैला": "bag", "थैले": "bag", "झोला": "bag", "bags": "bag", "बैग": "bag",
    "kapde": "clothes", "kapda": "clothes", "kapdo": "clothes", "kapdon": "clothes", "कपडे": "clothes", "कपडा": "clothes", "कपडों": "clothes", "cloth": "clothes", "clothing": "clothes", "garments": "clothes",
    "mandir": "temple", "mandiron": "temple", "मंदिर": "temple", "मंदिरों": "temple", "temples": "temple",
}
ORDER = ["item", "place", "category", "supplier", "department", "person", "vehicle", "driver", "user", "district"]
# Parts of names that are ordinary words too; alone they name nothing.
PLAIN = set("office trust local medical college center centre hospital clothes items item note book tee shirt detail details new not recorded plain printed house and the of month waste kit factory delhi road near camp at anand mukesh anurag sharma shri smt mr mrs dr ji".split()) - {"delhi"}


# Ordinary words that look like a name with a mistake
OTHER = set("weather leather whether rather another mother father master matter market water winter summer started shirtless court count courts taste tasks asked gana gaana gaane song songs".split())


class Names:
    def __init__(self, data):
        self.show = {}      # (kind, english) -> hindi
        self.exact = {}     # folded name -> [(kind, english)]
        self.parts = {}     # one word of a name -> {(kind, english)}
        self.kinds = {}
        self.all = {}       # the same with the ordinary words, for two words together: "medical college"
        for kind, en, hi in data.rows("SELECT kind, name, hindi FROM names")[1]:
            self.kinds.setdefault(kind, []).append(en)
            self.show[kind, en] = hi or en
            for n in filter(None, (en, hi)):
                f = " ".join(tokens(n))
                self.exact.setdefault(f, []).append((kind, en))
                for w in set(re.split(r"[\s\-]+", f)):
                    self.all.setdefault(w, set()).add((kind, en))
                    if len(w) >= 3 and w not in PLAIN and not w.isdigit():
                        self.parts.setdefault(w, set()).add((kind, en))
        self.longest = max([len(k.split()) for k in self.exact] + [4])

    def _hits(self, phrase: str, words: int):
        """Everything a phrase can mean, best kind first; None if nothing."""
        also = ALSO.get(phrase)
        for p in filter(None, (phrase, also, re.sub(r"(?<=[a-z]{3})s$", "", phrase), re.sub(r"(?<=[a-z]{3})es$", "", phrase))):
            if p in self.exact and not (words == 1 and len(p) < 3):
                best = min(self.exact[p], key=lambda x: ORDER.index(x[0]))
                # "Blanket" is an item, but whoever says "blankets" means the printed ones as well.
                more = [x for x in self.parts.get(p, ()) if x[0] == best[0]] if best[0] == "item" and words == 1 else []
                return sorted(set([best, *more]), key=lambda x: self.kinds[x[0]].index(x[1]))
        for p in filter(None, (also, phrase)):
            if p == "clothes":
                got = [("category", c) for c in self.kinds.get("category", []) if "clothes" in c.lower()]
                if got:
                    return got
            if p == "temple":
                return [("place_type", "temple")]
            if p == "woolen" and ("category", "Woolen clothes") in self.show:
                return [("category", "Woolen clothes")]
            if words > 1 and p == phrase:
                # Every word is a part of the same name: "bag 425", "medical college"
                sets = [self.all.get(w, set()) for w in p.split()]
                if any(len(w) > 3 for w in p.split()) and set.intersection(*sets):
                    return self._best(set.intersection(*sets))
                continue
            stem = re.sub(r"(?<=[a-z]{3})s$", "", p)
            for w in (p, stem):
                if w in self.parts and (len(w) >= 4 or p == also) and (w,) not in PHRASES:
                    return self._best(self.parts[w])
        return None

    def _best(self, hits):
        kind = min((h[0] for h in hits), key=ORDER.index)
        got = [h for h in hits if h[0] == kind]
        return sorted(got, key=lambda x: self.kinds[kind].index(x[1])) if len(got) <= 14 else None

    def find(self, toks: list) -> list:
        """Tokens with the names replaced by {"kind", "names", "said"}."""
        out, i = [], 0
        while i < len(toks):
            for n in range(min(self.longest, len(toks) - i), 0, -1):
                part = toks[i:i + n]
                if not all(isinstance(t, str) for t in part) or (n == 1 and re.fullmatch(r"[\d.\-/%]+", part[0])):
                    continue
                said = " ".join(part)
                if n == 1 and tuple(part) in PHRASES and said not in ALSO and said not in self.exact:
                    continue
                if n > 1 and (tuple(part) in PHRASES or (part[0],) in PHRASES and part[0] not in ALSO and said not in self.exact and said not in ALSO):
                    continue
                hits = self._hits(said, n)
                if hits:
                    out.append({"kind": hits[0][0], "names": [h[1] for h in hits], "said": said})
                    i += n
                    break
            else:
                out.append(toks[i])
                i += 1
        return self._narrow(self._typos(out))

    def _narrow(self, toks):
        """Words that decide between names: "trust bags", "bag with mrp 425", "woolen clothes"."""
        for i, t in enumerate(toks):
            if not isinstance(t, dict) or len(t.get("names", ())) < 2:
                continue
            for j in range(max(0, i - 3), min(len(toks), i + 5)):
                x = toks[j]
                if isinstance(x, str) and len(x) > 2 and x not in OTHER:
                    left = [n for n in t["names"] if (t["kind"], n) in self.all.get(x, ())]
                    if left:
                        t["names"] = left
                        toks[j] = ""
                elif isinstance(x, dict) and x is not t and x.get("kind") == t["kind"] and abs(i - j) == 1:
                    left = [n for n in t["names"] if n in x["names"]]
                    if left:
                        t["names"] = left
        return [t for t in toks if t != ""]

    def _typos(self, toks):
        """A word nobody knows may be a name with a typing mistake: "lalitpr", "mauranpur"."""
        words = [p for p in {**self.parts, **{a: 1 for a in ALSO if " " not in a}} if len(p) >= 4]
        out = []
        for t in toks:
            if isinstance(t, str) and len(t) >= 4 and (t,) not in PHRASES and re.fullmatch(r"[^\W\d_]+", t) and t not in PLAIN and t not in OTHER:
                score, best = max(((alike(t, w), w) for w in words), default=(0, None))
                if best and score >= (86 if len(t) < 6 else 79):
                    known = max((alike(t, p[0]) for p in PHRASES if len(p) == 1 and len(p[0]) >= 4), default=0)
                    hits = self._hits(best, 1)
                    if hits and score > known:
                        out.append({"kind": hits[0][0], "names": [h[1] for h in hits], "said": t, "guess": True})
                        continue
            out.append(t)
        return out

    def near(self, word: str, n: int = 4):
        every = [(alike(word, fold(en)), en) for (_, en) in self.show]
        return [en for s, en in sorted(every, reverse=True)[:n] if s >= 62]
