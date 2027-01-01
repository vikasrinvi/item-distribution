"""Ordinary conversation that needs no register: greetings, how are you, today's date, a small sum."""
import ast
import operator
import re
from datetime import date, datetime

from .words import fold

DAYS = {"en": "Monday Tuesday Wednesday Thursday Friday Saturday Sunday".split(), "hi": "सोमवार मंगलवार बुधवार गुरुवार शुक्रवार शनिवार रविवार".split()}
MONTHS = {"en": "January February March April May June July August September October November December".split(), "hi": "जनवरी फरवरी मार्च अप्रैल मई जून जुलाई अगस्त सितंबर अक्टूबर नवंबर दिसंबर".split()}
# The whole message has to be one of these, give or take a polite word. So no question about the register ends here.
SOFT = r"(?:hi+|hello|hey|ok|okay|so|oh|please|pls|dear|sir|madam|bhai|ji|yaar|sevarth|claude|ai|assistant|today|aaj|now|and|aur|जी|भाई|अरे|आज|और)"
SAY = {
    "how": (r"how (?:are|r) (?:you|u)(?: doing)?|how is (?:it going|everything|life)|how are things|what'?s up|(?:aap |tum |ap )?(?:kaise|kese|kaisa) (?:ho|hai|hain|ho aap|ho tum)|(?:aap |tum )?kya haal (?:hai|chaal)(?: hai)?|sab (?:theek|thik|badhiya)(?: hai)?|(?:आप |तुम )?कैसे (?:हो|हैं)(?: आप)?|क्या हाल (?:है|चाल)(?: है)?",
            "I am well and ready to help. How is your work going? You can ask me about donations, stock or places.", "मैं ठीक हूँ और मदद के लिए तैयार हूँ। आपका काम कैसा चल रहा है? दान, स्टॉक या जगहों के बारे में पूछ सकते हैं।"),
    "fine": (r"(?:i am|i'?m|im|we are)(?: also| very| all)? (?:fine|good|ok|okay|great|well|happy)(?: thanks| thank you| too)?|(?:main |mai |hum )?(?:theek|thik|badhiya|accha|achha) (?:hu|hun|hoon|hain)|(?:मैं |हम )?(?:ठीक|बढ़िया|अच्छा) (?:हूं|हूँ|हैं)",
             "Good to hear. What would you like to know?", "सुनकर अच्छा लगा। क्या जानना चाहेंगे?"),
    "day": (r"how (?:was|is) your (?:day|morning|evening|weekend)(?: going)?|(?:aapka |aaj ka )?din kaisa (?:raha|hai|gaya)|(?:आपका |आज का )?दिन कैसा (?:रहा|है|गया)", "Quiet and busy at once: I read the register, and it never complains. How was yours?", "अच्छा रहा, रजिस्टर पढ़ते हुए। आपका दिन कैसा रहा?"),
    "low": (r"(?:i am|i'?m|im|i feel|feeling)(?: very| so| really| a bit)? (?:sad|tired|stressed|upset|worried|lonely|exhausted|unwell|sick)|(?:main |mai |bahut )*(?:thak gaya|thak gayi|pareshan|udaas|dukhi)(?: hu| hun| hoon)?|(?:मैं |बहुत )*(?:थक गया|थक गई|परेशान|उदास|दुखी)(?: हूं| हूँ)?",
            "I am sorry to hear that. Take a short break if you can, and talk to someone you trust if it stays. If it is the work, tell me what you need and I will look it up.", "यह सुनकर अफसोस हुआ। हो सके तो थोड़ा आराम करें, और अगर ऐसा ही रहे तो किसी अपने से बात करें। काम की बात हो तो बताइए, मैं देख देता हूँ।"),
    "human": (r"are you (?:a |an )?(?:human|person|man|woman|real|robot|bot|machine|ai|computer)(?: person)?|(?:kya )?(?:aap|tum) (?:insaan|insan|robot|ai|machine) (?:ho|hai|hain)|(?:क्या )?(?:आप|तुम) (?:इंसान|रोबोट|मशीन) (?:हो|हैं)",
              "I am a computer program, not a person. I read the entries of this register and answer from them.", "मैं एक कंप्यूटर प्रोग्राम हूँ, इंसान नहीं। मैं इस रजिस्टर की एंट्रियां पढ़कर जवाब देता हूँ।"),
    "sorry": (r"(?:i am |i'?m )?sorry|my mistake|(?:maaf|maf) (?:karna|karo|kijiye|kare)|माफ (?:करना|कीजिए|करें)|सॉरी", "No problem at all. Please ask again.", "कोई बात नहीं। फिर से पूछिए।"),
    "meet": (r"(?:nice|glad|good|pleased|happy) to (?:meet|see|talk to) (?:you|u)|(?:aapse |aap se )?milkar (?:khushi|accha|achha)(?: hui| laga)?|(?:आपसे )?मिलकर (?:खुशी|अच्छा)(?: हुई| लगा)?", "Nice to meet you too! What can I look up for you?", "मुझे भी खुशी हुई! क्या देखकर बताऊं?"),
    "praise": (r"(?:very |so |really )?(?:good|nice|great|excellent|awesome|wonderful|amazing|perfect)(?: job| work| answer| one)?|well done|(?:that|this|it) (?:is|was) (?:very |really )?(?:helpful|useful|good|great|nice)|(?:very )?(?:helpful|useful)|you are (?:very |so )?(?:good|great|helpful|smart|nice)|(?:bahut |bohot )?(?:badhiya|accha|achha|acha|shabash|sahi)(?: kaam| jawab)?(?: hai| kiya)?|(?:बहुत )?(?:बढ़िया|अच्छा|शाबाश|सही)(?: काम| जवाब)?(?: है| किया)?",
               "Thank you! What would you like to look at next?", "धन्यवाद! अब आगे क्या देखना है?"),
    "wrong": (r"(?:this |that |it |the answer |your answer )?(?:is |was )?(?:wrong|not correct|incorrect|not right|not true)(?: answer)?|(?:this is |that is )(?:a )?wrong answer|you are wrong|(?:i )?(?:do not|don'?t) like (?:this|the|your) answer|(?:ye |yeh |yah )?(?:galat|sahi nahi)(?: hai| jawab| jawab hai| bataya)*|(?:यह |ये )?(?:गलत|सही नहीं)(?: है| जवाब| जवाब है| बताया)*|(?:you )?(?:did not|didn'?t|do not|don'?t) understand(?: me)?|samjhe nahi|samajh nahi aaya|(?:समझे नहीं|समझ नहीं आया)",
              "I am sorry. Look at the line below the answer: it shows which item, place and dates I counted. Ask again with the exact item, place or year, for example \"how many saris went to Babina in 2025-26\". If the entry itself is wrong, it can be corrected in the register.", "माफ कीजिए। जवाब के नीचे की लाइन देखें: वहां लिखा है कि कौन सा सामान, जगह और तारीख गिनी गई। सामान, जगह या साल साफ लिखकर फिर पूछें, जैसे \"2025-26 में बबीना को कितनी साड़ी दी\"। अगर एंट्री ही गलत है, तो उसे रजिस्टर में ठीक किया जा सकता है।"),
    "night": (r"good ?night|(?:good ?)?bye(?: bye)?|see you(?: later| tomorrow| soon)?|take care|have a (?:nice|good|great) (?:day|evening|night|weekend|time)|(?:phir|fir) milenge|alvida|shubh ratri|शुभ रात्रि|फिर मिलेंगे|अलविदा", "Goodbye, take care!", "फिर मिलेंगे, अपना ध्यान रखें!"),
    "year": (r"(?:wish you (?:a )?)?(?:very )?happy (?:new year|diwali|holi|dussehra|eid|christmas|republic day|independence day|birthday)|(?:naye? saa?l|diwali|holi) (?:ki )?(?:mubarak|shubhkamna\w*|badhai)(?: ho)?|(?:नए साल|दिवाली|दीपावली|होली) की (?:शुभकामना\S*|बधाई|मुबारक)", "Thank you, and the same to you and your family!", "धन्यवाद, आपको और आपके परिवार को भी शुभकामनाएं!"),
}
DATE = r"(?:what(?:'?s| is) )?(?:the )?(?:today'?s?|current) (?:date|day)(?: today)?|what(?:'?s| is) (?:the )?(?:date|day)(?: is it)?(?: today)?|what (?:date|day) is (?:it|today)(?: today)?|what is today|(?:aaj )?(?:kya|kaun ?sa|konsa|kaunsi|konsi) (?:date|din|tarikh|tareekh)(?: hai)?|aaj (?:ki )?(?:date|tarikh|tareekh|din)(?: kya)?(?: hai)?|aaj (?:kya|kaun ?sa|konsa) (?:date|din|tarikh|vaar)(?: hai)?|(?:आज )?(?:कौन सा दिन|कौन सी तारीख|क्या तारीख|क्या दिन)(?: है)?|आज (?:की )?तारीख(?: क्या)?(?: है)?"
DANGER = re.compile(r"\b(?:kill myself|suicide|end my life|want to die|(?:mar|marna) (?:jana|chaht[aie])|khudkushi|aatmhatya|jeena nahi)\b|आत्महत्या|खुदकुशी|मरना चाहत|जीना नहीं चाहत", re.I)
OPS = {ast.Add: operator.add, ast.Sub: operator.sub, ast.Mult: operator.mul, ast.Div: operator.truediv, ast.USub: operator.neg}


def find(question: str, today: str):
    """(key, more) when this is talk, else None"""
    low = " ".join(re.sub(r"[?!.,।]+(?=\s|$)", " ", fold(question)).split())
    if DANGER.search(low):
        return "danger", None
    if (n := sum_of(low)) is not None:
        return "sum", n
    if re.fullmatch(r"(?:what(?:'?s| is) (?:the )?(?:current )?time(?: is it)?(?: now)?|what time is it(?: now)?|time kya (?:hai|hua)(?: hai)?|kitne baje (?:hain|hai)|kitna baja(?: hai)?|क्या समय (?:है|हुआ है)|कितने बजे हैं|समय क्या (?:है|हुआ))", low):
        return "time", None
    if re.fullmatch(DATE, low):
        return "date", today
    short = re.sub(rf"^(?:{SOFT} )+|(?: {SOFT})+$", "", low)
    for k, (ways, *_) in SAY.items():
        if re.fullmatch(ways, low) or re.fullmatch(ways, short):
            return k, None
    if re.match(r"(?:hi+|hello|hey|good (?:morning|afternoon|evening)|namaste|namaskar|नमस्ते|नमस्कार)\b", low) and not re.sub(rf"(?:^| )(?:{SOFT}|good|morning|afternoon|evening|namaste|namaskar|नमस्ते|नमस्कार|there|everyone|all|team)(?= |$)", "", low).strip():
        return "hello", None
    return None


def sum_of(low: str):
    """The result of "250 * 400" or "15% of 2000", and None for everything else. Dates and years are no sums."""
    s = re.sub(r"^(?:what is|what's|whats|how much is|calculate|solve|find)\s+|\s*(?:=|is|kitna hota hai|kitna hoga|kitna hua|kitna|कितना होता है|कितना होगा|कितना)?\s*$", "", low)
    s = re.sub(r"(?<=\d),(?=\d)", "", s)
    s = re.sub(r"([\d.]+)\s*(?:%|percent)\s*(?:of|ka|का)?\s*([\d.]+)", r"(\1/100*\2)", s)
    for w, o in ((r"plus|jod|और जोड़", "+"), (r"minus|ghata", "-"), (r"times|multiplied by|multiply by|into|guna|गुना|×|x", "*"), (r"divided by|divide by|÷", "/")):
        s = re.sub(rf"(?<=[\d)])\s*(?:{w})\s*(?=[\d(])", f" {o} ", s)
    if len(s) > 80 or not re.fullmatch(r"[\d.+\-*/() ]+", s) or not re.search(r"\d\)?\s*[+*/]\s*\(?\d|\d\s+-\s+\d", s) or re.search(r"\*\*|20\d\d-\d\d|//|\d{1,4}[-/.]\d{1,2}[-/.]\d{2,4}", s):
        return None

    def work(n):
        if isinstance(n, ast.Constant) and isinstance(n.value, (int, float)):
            return n.value
        if isinstance(n, ast.BinOp) and type(n.op) in OPS:
            return OPS[type(n.op)](work(n.left), work(n.right))
        if isinstance(n, ast.UnaryOp) and type(n.op) in OPS:
            return OPS[type(n.op)](work(n.operand))
        raise ValueError
    try:
        return work(ast.parse(s.strip(), mode="eval").body)
    except (ValueError, SyntaxError, ZeroDivisionError, OverflowError):
        return None


def reply(key: str, more, lang: str, num) -> str:
    hi = lang == "hi"
    if key == "danger":
        return "मुझे यह पढ़कर आपकी चिंता हो रही है। कृपया अभी किसी अपने के पास रहें और उनसे बात करें। टेली-मानस 14416 पर मुफ्त में, दिन-रात बात कर सकते हैं। अगर अभी खतरा है, तो 112 पर फोन करें।" if hi else "I am worried about you after reading this. Please stay with someone you trust and talk to them now. You can call Tele-MANAS on 14416, free, day and night. If you are in danger right now, call 112."
    if key == "sum":
        return f"**{num(more)}**"
    if key == "time":
        n = datetime.now()
        return f"अभी **{n:%H:%M}** बजे हैं, इस कंप्यूटर की घड़ी के हिसाब से।" if hi else f"It is **{n:%H:%M}** by the clock of this computer."
    if key == "date":
        d = date.fromisoformat(more)
        day, month = DAYS[lang][d.weekday()], MONTHS[lang][d.month - 1]
        return f"आज **{day}, {d.day} {month} {d.year}** है।" if hi else f"Today is **{day}, {d.day} {month} {d.year}**."
    return SAY[key][2 if hi else 1]
