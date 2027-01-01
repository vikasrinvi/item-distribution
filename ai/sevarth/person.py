"""Questions about the person who asks and about this place: who am I, what may I do, my entries, who is the admin, what is
new today, which version is this, how many days until Diwali. Laravel sends what is known about the person in "info".
"""
import re
from datetime import date

ME = r"(?:my|mine|mera|meri|mere|apn[aie]|मेर[ाीे]|अपन[ाीे])"
ENTRY = r"(?:entr\w*|work|kaam|एंट्री\S*|काम|activity)"
WAYS = (
    ("who", r"^(?:so |hi |hello |tell me |do you know |kya )*(?:who (?:am i|i am|is me)|what am i|(?:main?|mein|mai|hum) (?:kaun|kon) (?:hu|hun|hoon|hai|hain)?|मैं कौन (?:हूं|हूँ)?|हम कौन (?:हैं)?)\b.*|^(?:what(?:'?s| is) |tell me |show |batao )*" + ME + r" (?:full )?(?:name|naam|profile|account|details?|user ?name|user|login name|identity|info|information|नाम|प्रोफाइल|खाता|जानकारी)\b.*|do you know (?:me|who i am)|(?:which|what) user am i|who is logged in|am i (?:the |an? )?(?:admin|manager)|kya main admin"),
    ("may", ME + r" (?:role|post|designation|rights?|permissions?|access|departments?|vibhag|adhikar|रोल|विभाग|अधिकार|अनुमति)|\bwhat (?:can|am|may|should) i (?:do|allowed|see|access|permitted)\b(?!.*\b(?:today|next|now|if|about|when|with|for|first|on|in)\b)|\b(?:which|what) (?:departments?|role) (?:am i|do i|i am)|\bmain? (?:yahan |yaha )?kya (?:kya )?kar sak\w*|मैं (?:यहां |यहाँ )?क्या (?:क्या )?कर सक"),
    ("users", r"\bwho(?:'s| is| are)? (?:the |our |my |your )?(?:admin\w*|administrator|manager|boss|in ?charge)\b(?!.*\bmost\b)|\b(?:admin|administrator) (?:kaun|kon)\b|एडमिन कौन|\bhow many (?:users?|accounts?|logins?|people use)\b|\b(?:list|show) (?:of |all )*users\b|\bwho (?:uses|can use|all use|all uses)\b|\bkitne (?:users?|log use)\b|कितने (?:यूजर|यूज़र)|\bwho(?:m)? (?:should|can|do) i (?:ask|contact|call|tell)\b|\bkis(?:se|ko) (?:puch|bol|sampark)\w*"),
    ("login", r"\bwho (?:has |all |is |was )?(?:logg?ed in|online|signed in|login)\b|\b(?:login|sign in) (?:history|time|log)\b|\bkis ?ne login\b"),
    ("version", r"\b(?:which|what|current|new) version\b|^version\b|\bversion (?:number|kya|of)\b|वर्जन|संस्करण"),
    ("org", r"\b(?:name|naam) (?:of|ka) (?:this |the |our |your )*(?:organi[sz]ation|trust|company|ngo|sanstha)|\b(?:our|this|which|hamari|what) (?:organi[sz]ation|trust|company|ngo|sanstha)(?: is this| name| ka naam| called)|(?:संस्था|ट्रस्ट) का नाम|\bwhere am i\b"),
    ("backup", r"\b(?:when|last|latest|any|kab)\b.*\bback ?up\b|\bback ?up\b.*\b(?:when|last|made|done|kab|hua)\b|बैकअप .*(?:कब|हुआ)|(?:कब|आखिरी) .*बैकअप"),
    ("net", r"\b(?:without|need|require|uses?|using|bina|chahiye) (?:the |an |any )?(?:internet|net|wi-?fi|online)\b|\bwork(?:s|ing)? offline\b|^offline\b|(?:internet|net) (?:chahiye|ke bina|zaruri|needed|required)|बिना इंटरनेट|इंटरनेट (?:के बिना|चाहिए|जरूरी)"),
    ("data", r"\b(?:from when|since when|how old|how much|how many years?(?: of)?|how many records?|kab se|kitna)\b.*\b(?:data|records?|register|history|entries are there|डेटा)\b(?!.*\bfrom\b.*\bto\b)|(?:कब से|कितना) .*(?:डेटा|रिकॉर्ड|हिसाब)"),
    ("lost", r"^(?:i |main? |mujhe |hum |मुझे |मैं )?(?:(?:do not|don'?t|dont|did not|didn'?t|cannot|can'?t) (?:understand|get it|know)|(?:kuch |kuchh |कुछ )?(?:samajh|samaj|समझ) (?:nahi|nhi|mein nahi|me nahi|नहीं|में नहीं)\b.*)(?: anything| this| it| what to (?:do|ask))*$|^confus\w*$"),
    ("feast", r"\bhow many days\b.*\b(?:until|till|to|for|left|before)\b|\bwhen is\b|\bkitne din\b.*\b(?:baki|bache|baad|me)\b|\bkab hai\b|कितने दिन|कब है"),
    ("today", r"^(?:so |tell me |and )*(?:what(?:'?s| is| has| all)? (?:happen\w*|new|going on|up)|what happened|anything (?:new|happen\w*)|any (?:update|updates|new entry|new entries|entry|entries)|did any ?(?:one|body) (?:make|enter|do|add|give)\b.*|(?:aaj )?(?:kya|kuch) (?:hua|naya|chal raha)\b.*|aaj ka (?:kaam|haal|update|hisab)|aaj kya\b.*|what (?:should|must) (?:i|we) do(?= (?:today|now))|what do (?:i|we) (?:have|need) to do|what to do|my work|work for|to ?do(?: list)?|today'?s (?:work|summary|update|report|entries)|summary of|क्या (?:हुआ|नया)|आज क्या\b.*|आज का (?:काम|हाल|हिसाब))(?: (?:entry|an entry|entries))?(?: (?:in the register|here|today|now|aaj|for|hai|है))*$"),
    ("mine", r"\b" + ME + r" (?:own |last |latest |new |today'?s |aakhri |akhri |aaj ki |आखिरी |आज की |\w+ )?" + ENTRY + r"|\b(?:did|have|has) i (?:enter\w*|make|made|do|done|add\w*|save\w*|fill\w*)\b|\bi (?:entered|made|saved|have entered|have made|filled)\b|\b(?:main?ne|maine|hamne) .*(?:entry|entries|bhar[ia]|enter)|मैंने .*(?:एंट्री|भर)"),
)
GUIDE = r"\bhow (?:do|to|can|should)\b|\bkaise\b|कैसे|\bchange|\bbadal|बदल|\bforgot|\bwrong\b|\bmistake|\bgalat|गलत|\bcorrect\b|\bdelete\b"


def find(low: str):
    """What is asked about the person or the place, or None."""
    low = " ".join(re.sub(r"[?!.,।]+", " ", low).split())
    if not low or len(low.split()) > 14 or re.search(GUIDE, low):
        return None
    for k, way in WAYS:
        if re.search(way, low):
            if k == "feast":
                from .ahead import feast
                if not feast(low, "2027-01-01"):
                    continue
            return k
    return None


def run(me, p) -> dict:
    d, t, info = me.d, me.t, me.info
    ask, low, today = p.extra["ask"], p.extra.get("low", ""), d.today
    name, role = info.get("me_name") or "", info.get("me_role") or ""
    lines = lambda k: [x for x in (info.get(k) or "").split("\n") if x]
    day = me.day
    num = lambda n: me.f(n, _Count(), False)
    from .offer import give
    w = lambda side: f"FROM {side} WHERE entered_by = ?"
    mine = lambda what, side, more="": d.one(f"SELECT {what} {w(side)}{more}", [name]) if d.has(side) and name else None

    if ask in ("who", "may"):
        if not name:
            return me.say(t("You are signed in to Sevarth. I was not told your name.", "आप सेवार्थ में लॉग इन हैं। मुझे आपका नाम नहीं बताया गया।"))
        deps = t("all departments", "सभी विभाग") if info.get("me_all") else ", ".join(me.name("department", x) for x in lines("me_departments")) or t("no department yet", "अभी कोई विभाग नहीं")
        text = [t(f"You are **{name}**" + (f", and your role here is **{role}**." if role else "."), f"आप **{name}** हैं" + (f", और यहां आपका रोल **{role}** है।" if role else "।"))]
        if re.search(r"am i|kya main", low) and re.search("admin", low):
            text = [t(f"**{'Yes' if info.get('me_admin') else 'No'}.** You are {name}, {role}.", f"**{'हां' if info.get('me_admin') else 'नहीं'}।** आप {name} हैं, {role}।")]
        text.append(t("- You work with: ", "- आपका काम इनमें है: ") + deps)
        may = lines("me_may")
        if ask == "may":
            text.append(t("**You may:**", "**आप यह कर सकते हैं:**"))
            text += [f"- {x}" for x in may] or [t("- nothing yet, please ask the admin", "- अभी कुछ नहीं, कृपया एडमिन से पूछें")]
            not info.get("me_admin") and text.append(t("If something is missing, ask the admin", "कुछ कम हो तो एडमिन से कहें") + (f": {', '.join(lines('admins'))}." if lines("admins") else "."))
        else:
            a, b = mine("COUNT(DISTINCT id)", "sent") or 0, mine("COUNT(DISTINCT id)", "received") or 0
            text.append(t(f"- You have made {num(a)} entries of goods given and {num(b)} of goods received.", f"- आपने दिए सामान की {num(a)} और आए सामान की {num(b)} एंट्रियां की हैं।") if a or b else t("- You have not made an entry yet.", "- आपने अभी कोई एंट्री नहीं की है।"))
        give(me, [t("What can I do here?", "मैं यहां क्या क्या कर सकता हूं?") if ask == "who" else t("Who am I?", "मैं कौन हूं?"), t("My last entries", "मेरी आखिरी एंट्री"), t("What can you do?", "तुम क्या कर सकते हो?")])
        return me.say(*text)

    if ask == "mine":
        span, args, when_ = "", [name], ""
        if p.times and p.times[0]["from"] and p.times[0]["to"]:
            span, args, when_ = " AND date BETWEEN ? AND ?", [name, p.times[0]["from"], p.times[0]["to"]], me.period(p.times[:1])
        rows = []
        for side, said in (("sent", t("given", "दिया")), ("received", t("received", "आया"))):
            if d.has(side):
                rows += [(dt, said, vr, it, q, "place" if side == "sent" else "supplier", to) for dt, vr, it, q, to in d.rows(f"SELECT date, vr, item, quantity, {'place' if side == 'sent' else 'supplier'} {w(side)}{span} ORDER BY date DESC, id DESC LIMIT 100", args)[1]]
        count = sum(d.one(f"SELECT COUNT(DISTINCT id) {w(s)}{span}", args) or 0 for s in ("sent", "received") if d.has(s))
        rows.sort(key=lambda r: r[0], reverse=True)
        me.out["value"] = count
        give(me, [t("What did we give this month?", "इस महीने क्या क्या दिया?"), t("Who am I?", "मैं कौन हूं?"), t("How do I correct a wrong entry?", "गलत एंट्री कैसे ठीक करें?")])
        if not count:
            return me.say(t(f"You have made no entry{' for ' + when_ if when_ else ' yet'}.", f"आपने {when_ + ' की' if when_ else 'अभी'} कोई एंट्री नहीं की है।"))
        text = [t(f"You have made **{num(count)} {'entry' if count == 1 else 'entries'}**{' with a date in ' + when_ if when_ else ''}. The newest:", f"आपने {when_ + ' की ' if when_ else ''}**{num(count)} {'एंट्री' if count == 1 else 'एंट्रियां'}** की हैं। सबसे नई:")]
        text += [f"- {day(r[0])}, {r[1]}: {me.name('item', r[3])} **{num(r[4])}**" + (f", {me.name('place', r[6]) if r[5] == 'place' else r[6]}" if r[6] and r[6] != "Not recorded" else "") + f" ({r[2]})" for r in rows[:5]]
        text.append(t("The day is the date of the goods, not the day on which it was typed.", "यह सामान की तारीख है, टाइप करने का दिन नहीं।"))
        me.table(t("My entries", "मेरी एंट्रियां"), [(t("Date", "तारीख"), "text"), (t("Kind", "प्रकार"), "text"), (t("VR number", "VR नंबर"), "text"), (t("Item", "सामान"), "text"), (t("Quantity", "संख्या"), "qty")], [(day(r[0]), r[1], r[2], me.name("item", r[3]), r[4]) for r in rows])
        return me.say(*text)

    if ask == "users":
        adm = ", ".join(f"**{x}**" for x in lines("admins")) or t("not known to me", "मुझे नहीं पता")
        n = info.get("users")
        give(me, [t("What can I do here?", "मैं यहां क्या क्या कर सकता हूं?"), t("Who am I?", "मैं कौन हूं?"), t("Who entered the most entries?", "सबसे ज्यादा एंट्री किसने की?")])
        return me.say(t(f"The admin of Sevarth here: {adm}. Ask there when a right, a user or a setting is missing.", f"यहां सेवार्थ के एडमिन: {adm}। अधिकार, यूजर या सेटिंग के लिए उन्हीं से कहें।"), t(f"**{n}** people have a login.", f"**{n}** लोगों का लॉगिन है।") if n and re.search(r"how many|kitne|कितने|list|show|uses?\b", low) else t("How many people have a login is shown to the admin only.", "कितने लोगों का लॉगिन है, यह सिर्फ एडमिन को दिखता है।") if re.search(r"how many|kitne|कितने", low) else "")
    if ask == "login":
        give(me, [t("Did anyone make an entry today?", "आज किसी ने एंट्री की?"), t("Who entered the most entries?", "सबसे ज्यादा एंट्री किसने की?")])
        return me.say(t("Sevarth does not write down who signs in. What is changed or entered is in the activity log, with name and time.", "सेवार्थ यह नहीं लिखता कि कौन लॉगिन करता है। जो बदला या भरा गया, वह नाम और समय के साथ गतिविधि लॉग में है।"))
    if ask == "version":
        return me.say(t(f"This is **Sevarth {info.get('version') or ''}**.", f"यह **सेवार्थ {info.get('version') or ''}** है।"))
    if ask == "org":
        o = info.get("organisation")
        give(me, [t("What is our work?", "हमारा काम क्या है?"), t("Give me a summary of this year", "इस साल का सारांश दो")])
        return me.say(t(f"This is the donation register of **{o}**." if o else "No name of the organisation is entered yet. The admin can do it in Settings.", f"यह **{o}** का दान रजिस्टर है।" if o else "संस्था का नाम अभी नहीं लिखा है। एडमिन सेटिंग्स में लिख सकता है।"))
    if ask == "net":
        return me.say(t("**No internet is needed.** Sevarth and I work on this computer. Only the first setup, updates, and an online AI service need it, if the admin has chosen one.", "**इंटरनेट की जरूरत नहीं।** सेवार्थ और मैं इसी कंप्यूटर पर चलते हैं। सिर्फ पहली बार लगाने, अपडेट, और ऑनलाइन AI सेवा के लिए चाहिए, अगर एडमिन ने चुनी हो।"))
    if ask == "backup":
        b = info.get("backup")
        give(me, [t("How do I make a backup?", "बैकअप कैसे बनाएं?")])
        if b is None:
            return me.say(t("Only the admin can see the backups. Please ask there.", "बैकअप सिर्फ एडमिन देख सकता है। कृपया उनसे पूछें।"))
        return me.say(t(f"The newest backup is from **{b}**." if b else "**There is no backup yet.** Please make one today.", f"सबसे नया बैकअप **{b}** का है।" if b else "**अभी कोई बैकअप नहीं है।** कृपया आज ही बनाएं।"))
    if ask == "data":
        r = [d.rows(f"SELECT MIN(date), MAX(date), COUNT(DISTINCT id) FROM {s}")[1][0] if d.has(s) else (None, None, 0) for s in ("sent", "received")]
        give(me, [t("Is there any mismatch in the data?", "क्या डेटा में कोई गड़बड़ी है?"), t("Give me a summary of this year", "इस साल का सारांश दो")])
        text = [t(f"- Goods {en}: **{num(x[2])}** entries, from {day(x[0])} to {day(x[1])}", f"- {hi} सामान: **{num(x[2])}** एंट्रियां, {day(x[0])} से {day(x[1])} तक") for x, en, hi in zip(r, ("given", "received"), ("दिया", "आया")) if x[2]]
        me.out["value"] = [[x, y[2]] for x, y in zip(("sent", "received"), r)]
        return me.say(t("**This is in the register:**", "**रजिस्टर में यह है:**"), *text) if text else me.say(t("The register is still empty.", "रजिस्टर अभी खाली है।"))
    if ask == "feast":
        from .ahead import feast
        f = feast(low, today)
        n = (date.fromisoformat(f[1]) - date.fromisoformat(today)).days
        what = f[0].title()
        give(me, [t(f"What do we need for {what}?", f"{what} के लिए क्या चाहिए?"), t("What should we buy now?", "अभी क्या क्या मंगाना है?")] if info.get("reports") else [])
        me.out["value"] = n
        return me.say(t(f"{what} is on **{day(f[1])}**, " + (f"in **{num(n)} days**." if n > 1 else "tomorrow." if n else "today!"), f"{what} **{day(f[1])}** को है, " + (f"**{num(n)} दिन** बाद।" if n > 1 else "कल।" if n else "आज!")))
    if ask == "lost":
        give(me)
        return me.say(t("No problem, we take it step by step. **Press one of these questions**, and you see what I can do:", "कोई बात नहीं, धीरे-धीरे करते हैं। **इनमें से कोई सवाल दबाएं**, तो समझ आ जाएगा कि मैं क्या कर सकता हूं:"))
    return today_(me, t, d, day, num, give)


def today_(me, t, d, day, num, give):
    """What is going on: entries of today, the newest one, drafts that wait, what is low."""
    text, today = [], d.today
    for side, en, hi in (("sent", "given", "दिया"), ("received", "received", "आया")):
        if not d.has(side):
            continue
        n, q = d.rows(f"SELECT COUNT(DISTINCT id), SUM(quantity) FROM {side} WHERE date = ?", [today])[1][0]
        last = d.rows(f"SELECT date, item, quantity FROM {side} WHERE date < ? ORDER BY date DESC, id DESC LIMIT 1", [today])[1]
        if n:
            text.append(t(f"- Goods {en} today: **{num(q)}** pieces in {num(n)} {'entry' if n == 1 else 'entries'}", f"- आज {hi} सामान: {num(n)} एंट्री में **{num(q)}** नग"))
        else:
            text.append(t(f"- Goods {en}: no entry for today", f"- {hi} सामान: आज की कोई एंट्री नहीं") + (t(f". The last was on {day(last[0][0])}", f"। आखिरी {day(last[0][0])} को थी") if last else ""))
    wait = d.one("SELECT COUNT(DISTINCT id) FROM drafts") if d.has("drafts") else 0
    wait and text.append(t(f"- **{num(wait)}** not finished {'entry waits' if wait == 1 else 'entries wait'} to be completed", f"- **{num(wait)}** अधूरी एंट्री पूरी करनी है"))
    low = d.list("SELECT item FROM stock WHERE active = 1 AND (in_stock <= 0 OR (minimum IS NOT NULL AND in_stock < minimum)) ORDER BY item") if d.has("stock") else []
    low and text.append(t("- Empty or too low: ", "- खाली या कम: ") + ", ".join(me.name("item", i) for i in low[:6]) + (t(f" and {len(low) - 6} more", f" और {len(low) - 6}") if len(low) > 6 else ""))
    give(me, [t("What should we buy now?", "अभी क्या क्या मंगाना है?") if me.info.get("reports") else "", t("Show drafts", "ड्राफ्ट दिखाओ") if wait else "", t("Is there any mismatch in the data?", "क्या डेटा में कोई गड़बड़ी है?") if me.info.get("reports") else "", t("My last entries", "मेरी आखिरी एंट्री")])
    return me.say(t(f"**Today, {day(today)}:**", f"**आज, {day(today)}:**"), *text)


class _Count:
    measure, side = "quantity", "sent"
