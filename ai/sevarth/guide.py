"""Finds the topic of the help guide that fits a question."""
import re

from .words import alike, canon, fold, tokens


def known(question: str, data) -> bool:
    """Does a word of the question stand in a title of the guide?"""
    titles = " ".join(r[0] for r in data.rows("SELECT title || ' ' || key FROM guide")[1]) if data.has("guide") else ""
    have = set(tokens(titles)) | {"vr", "pin", "draft"}
    return any(w in have for w in tokens(question) if len(w) > 1 and w not in ("a", "an", "the", "is", "of", "in", "and", "what", "does", "mean", "kya", "hai", "का", "की", "है", "और", "क्या"))


def best(question: str, rows):
    if not rows:
        return None
    # Hindi in English letters is looked for by its plain English words as well.
    q = " ".join(t for t in tokens(question) if len(t) > 2) + " " + " ".join(w for w in canon(tokens(question))[0] if w not in ("how to", "sent", "item"))
    more = {"password": "login password sign in", "pin": "login pin password", "delete": "mistake cancel this entry", "edit": "mistake correct this entry", "enter": "enter new entry", "backup": "backup restore data", "excel": "import excel sheet", "import": "import excel", "language": "language hindi english login", "hindi": "language hindi english login",
            "user": "users add user role", "photo": "photos", "price": "prices item prices", "print": "print gate pass", "camp": "donate directly", "donate": "donate directly", "count": "stock count"}
    hindi = {"पासवर्ड": "password", "पिन": "pin", "बैकअप": "backup", "प्रिंट": "print gate pass enter goods sent", "यूजर": "user", "भाषा": "language", "फोटो": "photo", "एक्सेल": "excel", "मिटा": "delete", "हटा": "delete", "गलत": "delete"}
    q += " " + " ".join(v for k, v in hindi.items() if fold(k) in fold(question))
    if re.search(r"\bentries\b", q) and not re.search(r"\b(edit|delete)\b", q):
        q += " enter goods received new entry enter goods sent"
    q += " " + " ".join(v for k, v in more.items() if re.search(rf"\b{k}", q))
    try:
        from sklearn.feature_extraction.text import TfidfVectorizer
        v = TfidfVectorizer(analyzer="char_wb", ngram_range=(3, 5), sublinear_tf=True, preprocessor=fold)
        m = v.fit_transform([r[5] for r in rows] + [r[1] + " " + r[0] for r in rows])
        s = (m @ v.transform([q]).T).toarray().ravel()
        n = len(rows)
        s = [s[i] + 1.5 * s[n + i] for i in range(n)]
    except ImportError:
        words = [w for w in set(q.split()) if len(w) > 3]
        s = [sum(min(3, fold(r[5]).count(w[:-1])) + 4 * (w[:-1] in fold(r[1] + r[0])) for w in words) for r in rows]
    i = max(range(len(rows)), key=lambda k: s[k])
    return rows[i] if s[i] > .05 else None
