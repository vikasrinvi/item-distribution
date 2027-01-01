"""Every question about the time to come: is it enough, when is it finished, what to buy, what will it cost, which place,
how many gate passes, what will be left, what if. find() says what is asked, run() answers in plain words, the answer first.
The figures come from plan.Months.
"""
import calendar
import re
from datetime import date, timedelta

from . import plan, when
from .plan import name, nice, no

PEOPLE = r"(?:people|persons?|families|men|women|children|kids|students|beneficiaries|poor|log|logo\w*|parivar\w*|aadmi\w*|bacch\w*|bach\w*|लोग\S*|परिवार\S*|बच्च\S*)$"
SUM = r"(\d+(?:\.\d+)?) ?(lakhs?|lacs?|crores?|thousand|hazar|hajar|लाख|करोड़|करोड़|हजार)"
WILL = r"\b(?:will|would|going to|gonna|shall|should|can|could|need\w*|require\w*|next|coming|upcoming|future|ahead|expect\w*|forecast\w*|forcast\w*|predict\w*|estimat\w*|hog[aie]|honge|paye?g[aie]|payenge|rahe?g[aie]|rahenge|bache?g[aie]|lage?g[aie]|lagenge|chale?g[aie]|chalenge|aage|jaye?g[aie]|jayenge|agl[aei]|aane wal\w*|aney|chahiy?e|anuman|andaz\w*|padeg[aie])\b|होग|होंग|रहेग|बचेग|लगेग|लगेंग|आगे|अगल|आने वाल|चाहिए|अनुमान|पड़?ेग"
PAST = r"\b(?:did|was|were|gave|went|bought|ordered|received|spent|last (?:year|month|week|winter|summer|season)|pichhl\w*|pichl\w*|diy[ae]|di|gay[aie]|tha|thi|the gaye|aay[ae]|kharid[aei]|manga(?:ya|ye|yi))\b|पिछल|गया|गई|गए|दिया|दी(?= |$)|था|थी|थे|खरीदा|मंगाया|आया|हुआ|हुए|हुई|बने|बनी|बांटा|बांटे|भेज[ाेी](?= |$)|मांग[ाेी](?= |$)|मिल[ाेी](?= |$)|(?<!be )\b(?:given|sent|distributed|donated|dispatched)\b|\b(?:hua|hue|hui|bant[ae]|bheje?|mil[aie]|bane|mange|maange)\b"
BUY = r"\b(?:buy|buying|order|ordering|purchase|purchasing|procure|procurement|kharid\w*|mangan\w*|mangwan\w*|mangaye?|mangaen|mangay?ein|mangau|mangaun)\b|खरीद|मंगा|मँगा"
GOODS = r"stock|store|godown|inventory|goods|items?|saman|samaan|maal|clothes|स्टॉक|सामान|माल"
FEAST = {  # the month in which it falls; the day for the feasts that move
    r"diwali|deepawali|dipawali|दिवाली|दीपावली|दीवाली": {2027: "10-29", 2028: "10-17", 2029: "11-05", 2030: "10-26"},
    r"\bholi\b|होली": {2027: "03-22", 2028: "03-11", 2029: "03-01", 2030: "03-20"},
    r"independence day|15 august|swatantrata diwas|स्वतंत्रता दिवस": "08-15", r"republic day|26 january|gantantra diwas|गणतंत्र दिवस": "01-26",
    r"christmas|क्रिसमस": "12-25", r"makar sankranti|sankranti|मकर संक्रांति|संक्रांति": "01-14", r"gandhi jayanti|गांधी जयंती": "10-02", r"new year'?s? (?:day|eve)|naya saal|नया साल": "01-01",
}


def feast(low: str, today: str):
    """(name as typed, the next date)"""
    for k, v in FEAST.items():
        if m := re.search(k, low):
            for y in range(int(today[:4]), int(today[:4]) + 3):
                d = v if isinstance(v, str) else v.get(y)
                if d and f"{y}-{d}" >= today:
                    return m[0].strip(), f"{y}-{d}"
    return None


def factor(low: str):
    """"Double", "20% more" -> 2, 1.2"""
    if re.search(r"\bdoubl\w*|\btwice\b|\bdugun[aie]\b|\bdogun[aie]\b|दुगुन|दोगुन|दुगन", low):
        return 2
    if re.search(r"\btripl\w*|\bthrice\b|\bthree times\b|\bt[ie]gun[aie]\b|\bteen gun[aie]\b|तिगुन|तीन गुन", low):
        return 3
    if re.search(r"\bhalf\b|\bhalve[sd]?\b|\baadh[aie]\b|\badh[aie]\b|आधा|आधी", low):
        return .5
    if m := re.search(r"(\d+(?:\.\d+)?) ?(?:%|percent|per cent|pratishat|fis[ai]di|प्रतिशत|फीसदी)", low):
        down = re.search(r"\b(?:less|lower|fewer|decreas\w*|reduc\w*|fall\w*|drop\w*|down|kam|ghat\w*)\b|कम|घट", low)
        return max(0, 1 + (-1 if down else 1) * float(m[1]) / 100)
    return None


def how(low: str, on: str = None):
    """"How do you calculate min and max?": what is to be explained, or None. "on": what the answer before was about."""
    r = lambda x: re.search(x, low)
    calc = r(r"\bcal+[ck]?\w*l\w*t\w*|\bcompute\w*|\bformula\b|\blogic\b|\bbasis\b|\bmethod\w*|\bwork(?:s|ed|ing)? (?:it |this |that |them )?out\b|\bderive\w*|\bdetermin\w*|\bdecid\w*|\barriv\w*|\bnik[a]+l\w*|\bhisa+b (?:lag|kar|ki|nik)\w*|\baa?dha+r\b|\bganana\b|निकाल|निकला|हिसाब (?:लगा|कर|कि)|आधार|गणना|फॉर्मूला|सूत्र")
    ask = r(r"\b(?:how|why|explain\w*|what is the|which|what basis|tell|show|kais[aei]|kyu\w*|kyon|kis|kya|samjha\w*|batao)\b|कैसे|क्यों|किस|समझा|बता") or len(low.split()) < 5
    about = "levels" if r(r"\bmin(?:imum)?\b|\bmax(?:imum)?\b|\bat (?:least|most)\b|safety stock|stock levels?|re-?order level|kam se kam|nyunt\w*|adhikt\w*|न्यूनतम|अधिकतम|कम से कम|ज्यादा से ज्यादा") else \
        "money" if r(r"\bbudget|बजट|\b(?:expected|future) cost") else "buy" if r(r"\b(?:buy\w*|order|purchase) (?:list|quantity|figures?|amount)|\bto (?:buy|order)\b|खरीद|मंगा") else "out" if r(r"\bfinish|run out|khatam|खत्म") else \
        "expect" if r(r"\bfor(?:e)?cast|estimat|predict|\bguess|\bexpected|anuman|andaz|अनुमान|अंदाज") else None
    if re.search(r"\b(?:vr|gate ?pass|login|password|percent\w*|average|opening|closing)\b", low):
        return None
    if about and ask and (calc or r(r"\bhow (?:does|do|is|are|did) .*\b(?:work|made|come|get|got|fixed|set)\b|\bexplain|samjha|समझा") or about == "levels" and r(r"\bmeaning\b|matlab|मतलब|\bwhat (?:do|does|is) .*\bat (?:least|most)\b")):
        return about
    this = r(r"\b(?:this|that|these|those|it|you|number\w*|figures?|ye|yah|yeh|isk[aie]|inka)\b|यह|ये|इस")
    other = r(r"\b(?:stock|values?|donations?|price|year|month|items?|places?)\b|स्टॉक|दान|कीमत|मूल्य")
    if on and len(low.split()) < 10 and (calc and ask and (this or not other) or r(r"^ *(?:but |so )?(?:why|how|how so|kaise|kyu\w*|kyon|कैसे|क्यों)\b *(?:this |so |only |sirf )?(?:much|many|many\?|\d[\d,]*|itn[aie]|इतन\S*)? *\??$|\bhow (?:did|do) you (?:get|know|say)\b|\bwhy (?:did|do) you say\b|\bwhere (?:did|do|does) .*\bfrom\b|\bexplain\b.*\b(?:this|it)\b|^ *explain *$|\b(?:ye|yah|yeh|itn[aie]) kaise\b|यह कैसे|ये कैसे|इतना कैसे")):
        return on if on in ("levels", "money", "buy", "out") else "buy" if on in ("enough", "what_if", "extra") else "expect"
    return "all" if calc and ask and not other and not on and len(low.split()) < 9 and not r(r"\bdecid|aa?dha+r card|आधार कार्ड") else None


def find(low: str, ahead: bool, where: dict, number=None, today="2000-01-01"):
    """What is asked about the time to come, or None. "ahead": a period named in the question is not over yet."""
    low = " " + low.strip() + " "
    r = lambda x: re.search(x, low)
    if r(r"^ *(?:how (?:do|can) (?:i|we)|how to|kaise)\b") and not r(r"how (?:do|can) (?:i|we) (?:know|see|tell)"):
        return None
    if r(r"\b(?:import\w*|upload\w*|sheets?|excel|entry|password|software|print\w*|login)\b|एंट्री|शीट|एक्सेल") or r(r"\b(?:right|best|good|sahi) (?:time|samay)\b|\bprepar\w*|\btaiy?ya?ri\b|सही समय|तैयारी") and not feast(low, today):
        return None
    if r(r"\bhow (?:does|do|is)\b.*\b(?:work|made|calculated|computed|worked out)\b|\bwhat is (?:an? |the )?(?:forecast|estimate|prediction)\b|\bmeaning\b|matlab|मतलब"):
        return None
    if r(r"\b(?:finished|run out of|ran out|khatam ho (?:gay|chuk)\w*|khatam h(?:ai|ain)?|empty)\b|खत्म (?:हो (?:गय|गए|चुक)|है|हैं)") and not ahead and not r(r"\b(?:will|when|kab|going|be)\b|कब|होन"):
        return None
    will, past = bool(r(WILL)) or ahead, bool(r(PAST)) and not ahead
    fest = feast(low, today)
    est = r(r"\bforecast\w*|\bforcast\w*|\bpredict\w*|\bestimat\w*|\bprojection|\banuman|\bandaz|अनुमान|अंदाज")
    if (est or r(r"\b(?:these|this|your) (?:figures?|numbers?)\b")) and r(r"\b(?:correct|accura\w*|right|reliab\w*|trust\w*|sure|certain|wrong|true|believe|sahi|pakka|bharos\w*|galat|depend)\b|सही|पक्का|भरोस|गलत"):
        return "sure"
    if r(r"\bprices?\b|\brates?\b|\bdaam\b|कीमत|दाम") and r(r"\bwill\b|next|hog[aie]|badheg|होग|बढ़?ेग") and r(r"increas|decreas|change|rise|fall|go (?:up|down)|badh|ghat|hog[aie]|\bbe\b|बढ़?|घट|होग") and not past:
        return "price"
    if r(r"\bcompar\w*|\bmukabl\w*|\bvs\b|versus|तुलना|मुकाब") and (r(r"\bnext (?:year|month|season)|\bcoming|agl[ae] (?:saal|mahin)|अगल") or est):
        return "trend"
    cond = r(r"\b(?:if|suppose|assume|agar|maan lo|man lo|yadi)\b|अगर|यदि|मान लो")
    if factor(low) is not None and not past and (cond or will) and not r(r"\bmore than\b|compare"):
        return "what_if"
    if not past and r(r"\b(?:do not|don'?t|dont|without|never|stop|nahi|nahin|na|no)\b (?:\w+ )?(?:buy\w*|order\w*|purchas\w*|kharid\w*|manga\w*|new stock)|(?:नहीं|न|ना|बिना) (?:खरीद|मंगा)|(?:खरीद|मंगा)\S* नहीं") and (cond or r(r"\bwhat (?:will|would) happen|kya hoga|क्या होगा|\bwithout\b")):
        return "out"
    if not past and r(r"slow[- ]moving|dead stock|over ?stock\w*|(?:too much|extra|excess|surplus|unnecessary|unused) (?:stock|goods|items?|saman|maal)|\b(?:not|don'?t|dont|no need to|avoid|stop|nahi|nahin|mat)\b (?:\w+ ){0,2}(?:buy\w*|order\w*|purchas\w*|kharid\w*|manga\w*)|(?:kharid|manga)\w* (?:ki )?(?:nahi|nahin|mat|zaru?rat nahi)|(?:stock|maal|saman) (?:(?!sabse)\w+ )?(?:jy?ada|zyada|faltu|bekar)\b|(?:नहीं|मत|न) (?:खरीद|मंगा)|(?:खरीद|मंगा)\S* (?:की जरूरत )?नहीं|फालतू"):
        return "extra"
    if number and not past and r(r"\b\d[\d,]* (?:\w+ )?(?:people|persons?|families|men|women|children|kids|students|beneficiaries|poor|log\w*|parivar\w*|aadmi\w*|bacch\w*|bach\w*)\b|\d (?:\S+ )?(?:लोग|परिवार|बच्च|आदमी|महिला)") and (will or r(r"\b(?:for|ke liye|enough|possible)\b|के लिए|काफी")) and not where.get("item"):
        return "people"
    if not past and r(r"how many (?:people|persons?|families|men|women|children|beneficiaries|poor)|kitne (?:log\w*|parivar\w*|aadmi\w*)|कितने (?:लोग|परिवार|आदमी)") and (r(GOODS) or where) and r(r"\b(?:can|could|enough|serve|cover|sak\w*|stock)\b|सक|स्टॉक"):
        return "people"
    if r(SUM) and not past and r(r"\b(?:enough|sufficient|ka+fi)\b|काफी|पर्याप्त"):
        return "money"
    if not past and (r(r"\b(?:enough|sufficient|suffice|adequate|ka+fi|paryapt|pura pad\w*|poora pad\w*|kam (?:to )?(?:nahi )?pad\w*)\b|काफी|काफ़ी|पर्याप्त|पूरा पड़|कम तो नहीं") or number and r(r"\bcan (?:we|i)\b|\b(?:de|bhej|bant|baant) sak\w*|दे सक|भेज सक|बांट सक|\bif (?:we|i)\b|\bagar\b|अगर|\bpossible\b|\bready for\b")) and not r(r"enough (?:data|history|information)|\bkaafi (?:accha|badhiya)"):
        if where.get("item") or where.get("category") or where.get("department") or will or r(GOODS) or fest:
            return "enough"
    if ahead and not past and (where.get("item") or where.get("category")) and r(r"\bchale?g[aie]\b|\bchal (?:jay|sak)\w*|\blasts?\b (?:till|until|for|to|up to)|चलेग|चल जाए"):
        return "enough"
    if not past and r(r"\bhow many (?:more )?(?:days|weeks|months)\b.*\bstock\b|\bkitne (?:din|hafte|mahine)\b.*\b(?:stock|maal|saman)\b|कितने (?:दिन|महीन)\S* .*(?:स्टॉक|माल)|\bstock\b.*\bkitne din"):
        return "out"
    if not past and (r(r"\b(?:when|by when|how (?:long|many (?:days|months|weeks|more days|more months))|until when|till when|first|soon|which|what|will|kab|kab tak|kitne (?:din|mahin\w*)|kaun|kaunsa|pehle|pahle|jaldi|about to|going to)\b|कब|कितने (?:दिन|महीन)|कौन|पहले|जल्दी|वाल")
                     and r(r"\b(?:finish\w*|run(?:s|ning)? (?:out|short)|stock ?out|exhaust\w*|khatam|khatm|khtm|samapt|be (?:empty|zero|short|over|low|less)|(?:get|become|go) (?:empty|zero|short|low)|end up empty|shortage|chale?g[aie]|chalenge|kam pad\w*)\b|(?:stock|it|they|these|this|we have|goods|saris?|will|does|do)\b.* lasts?\b|खत्म|ख़त्म|समाप्त|चलेग|कम पड़")):
        return "out"
    if r(r"\b(?:what|how much|how many|kitn[aie]|kya|expected|closing)\b|कितन|क्या") and r(r"\b(?:stock|balance)\b.*\b(?:will|be|by|at the end|hog[aie]|rahe?g[aie]|end of)\b|\b(?:will|expected|closing)\b.*\b(?:stock|balance|left|remain\w*|leftover)\b|\bbache?g[aie]\b|\bbachenge\b|बचेग|बचेंग|(?:स्टॉक|बाकी).*(?:होग|रहेग)|stock.*(?:hoga|rahega)") and not past and (ahead or r(r"\b(?:will|expected|hog[aie]|rahe?g[aie]|bache?g[aie]|bachenge)\b|बचेग|बचेंग|होग|रहेग")) and not r(BUY) and not r(r"\bneed|\brequire|chahiye|चाहिए|\bkeep\b|rakh"):
        return "left"
    if plan.levels(low.strip(), "item" in where):
        return "levels"
    if r(r"\b(?:increas\w*|decreas\w*|grow\w*|rise|rising|fall|falling|go(?:ing)? (?:up|down)|up or down|badh\w*|ghat\w*|more or less|trend|higher or lower)\b|बढ़?|घट") and (r(r"\b(?:will|next|coming|future|going|expect\w*|forecast)\b|\b(?:badh|ghat)(?:eg|en|ne wal)\w*|बढ़?ेग|घटेग|बढ़?ेंग") or r(r"up or down")) and r(r"\b(?:donat\w*|need\w*|demand|requirement|giving|daan|dan|distribut\w*|dispatch\w*|expens\w*|cost)\b|दान|जरूरत|मांग|खर्च") and not r(r"\bprices?\b|\brates?\b") and not where.get("place"):
        return "trend"
    if ahead and will and r(r"\bhow many times\b|\bhow often\b|\bkitn[ie] ba+r\b|कितनी बार"):
        return "docs"
    if r(r"\b(?:gate ?pass(?:es)?|challans?|trips?|vehicles?|gaadi\w*|gadi\w*|trucks?|dispatches)\b|गेट पास|गाड़ी|गाड़ियां") and (ahead or r(r"\bwill\b|hog[aie]|honge|lagenge|lagegi|होंग|लगेंग")) and r(r"\b(?:how many|kitn[aie]|expect\w*|forecast|number of)\b|कितन"):
        return "docs"
    if r(r"\b(?:busiest|peak|highest demand|most (?:demand|need\w*|busy)|heaviest|maximum (?:demand|need)|sabse (?:jy?ada|zyada) (?:zaroorat|jarurat|kaam|demand))\b|सबसे ज्यादा (?:जरूरत|मांग|काम)") and r(r"\bmonths?\b|\bseason\b|mahin|महीन") and (will and not past):
        return "busy"
    if not past and (r(r"\bseason(?:al|[- ]?wise)?\b.*\b(?:demand|need|requirement)|\b(?:demand|need|requirement)\b.*\bseason") or r(r"\b(?:which|what|kis|kaun\w*) (?:mont\w*|mahin\w*)\b.*\b(?:need|demand|lagt[aie]|lage?g[aie]|zaroorat|jarurat|chahiye)\b|किस महीने .*(?:जरूरत|लगत|लगेग|चाहिए|मांग)")):
        return "busy"
    money = r(r"\b(?:budget\w*|cost\w*|money|rupees?|rs|amount|paisa|paise|paiso|kharch\w*|rupa?y\w*|spend\w*|expens\w*|expenditure|fund\w*|invest\w*|lagat)\b|बजट|खर्च|पैस|लागत|रुपय")
    if r(BUY) and money and not past and r(r"\b(?:what|which|kya|list)\b|क्या") and not r(r"how much money|budget|बजट"):
        return "buy"
    if money and not past and (ahead or est or fest or r(r"\bbudget|बजट") or r(r"\b(?:will|need\w*|require\w*|lage?g[aie]|lagenge|hog[aie]|padeg[aie]|chahiye)\b|लगेग|होग|चाहिए") or r(r"\bto (?:buy|order|fill)|\bshould")) and not r(r"\bprices?\b|\b(?:one|ek|each) (?:piece|sari|item)"):
        return "money"
    if (r(r"^ *who\b|\bkis(?:ko|e)\b") or r(r"किसे|किसको")) and will and not past and r(r"\bneed\w*|\brequir\w*|\bwant\b|chahiye|zaroorat|चाहिए|जरूरत"):
        return "place"
    if r(r"\b(?:which|what|kaun\w*|kis|top) (?:\d+ )?(?:places?|villages?|towns?|cit(?:y|ies)|areas?|jagah\w*|gaon)\b|किस जगह|कौन सी जगह") and (ahead or will) and not past and r(r"\b(?:need\w*|require\w*|demand|ask|want|get|receive|chahiye|zaroorat|jarurat|lage?g[aie]|forecast)\b|चाहिए|जरूरत|मांग"):
        return "place"
    if not past and r(BUY) and (will or r(r"\b(?:what|kya|how (?:much|many)|kitn[aie]|when|kab|list|which|hai|ho|karu|karna|now|abhi|plan)\b|क्या|कितन|कब|है")) and not r(r"\bfrom (?:whom|where|which)|supplier|\bkisse\b|\bkahan se\b|कहां से|\bbuy list of|\border (?:number|no)\b|\bin order\b|\bpurchases\b"):
        return "buy"
    if not past and (r(r"\b(?:shopping|buying) list\b") or r(r"\b(?:advi[cs]e|suggest\w*|sala+h|sujhav|tips?)\b|सलाह|सुझाव") and r(r"\bstock\b|स्टॉक")):
        return "buy"
    if not past and (r(r"\bhow will\b.*\bbe\b|\bkais[aie] (?:rahe?g|hog)[aie]\b|कैस[ाीे] (?:रहेग|होग)") and ahead or r(r"^ *(?:tell me |show |about )*(?:the )?future *\??$|\bwhat (?:will|is going to) happen\b|\bbhavishya\b|भविष्य|kya hone wala|क्या होने वाला")):
        return "overview"
    if not past and (where.get("item") or where.get("category")) and (r(r"\b(?:demand|requirement|consumption|usage)\b|मांग|खपत") and not r(r"highest|most|least|lowest|which") or r(plan.MONTHLY) and r(r"\blagt[aie]\b|\blagte\b|\b(?:do|usually) (?:we )?(?:usually )?(?:need|use|require)\b|लगत")):
        return "expect"
    if plan.wanted(low, ahead) or est and not past or ahead and r(r"\b(?:expected|demand|requirement|need\w*|require\w*|chahiye|lage?g[aie]|lagenge)\b|चाहिए|लगेग|जरूरत|मांग"):
        return "expect" if r(plan.MONTHLY) and r(r"wise|each|every|per|by month|month by month|month-?ly|har\b|हर|वार") or where or r(r"\b(?:how many|how much|kitn[aie]|pieces)\b|कितन") or r(r"\b(?:department|category|vibhag|type)\b|विभाग") else "overview"
    if fest and not past and (will or r(r"\b(?:plan\w*|prepar\w*|taiyari|ready|ke liye|for)\b|तैयारी|के लिए")) and not r(r"\bhappy\b|shubh|mubarak|बधाई|शुभ"):
        return "overview"
    return None


# ---------------------------------------------------------------------------------------------------------------------

class Ahead:
    def __init__(self, me, p):
        from .answer import WORD
        self.WORD, self.me, self.p, self.d, self.t = WORD, me, p, me.d, me.t
        d = me.d
        self.cash = bool(me.info.get("values"))
        self.now = date.fromisoformat(d.today)
        self.w, self.a = me.where(type(p)(**{**p.state(), "side": "sent", "times": [], "extra": {}}), [])
        self.h = plan.Months(d, d.today, self.w, self.a)
        # The store is one, whoever gets the goods
        self.all = plan.Months(d, d.today) if "place" in p.where else self.h
        rows = d.rows("SELECT item, in_stock, price, active, category, department FROM stock")[1] if d.has("stock") else []
        ok = lambda r: r[3] and all(r[k] in p.where[n] for n, k in (("item", 0), ("category", 4), ("department", 5)) if p.where.get(n))
        self.have = {r[0]: r[1] or 0 for r in rows if ok(r)}
        self.price = {i: x for i, x in d.rows("SELECT item, MAX(price) FROM sent GROUP BY item")[1]} if self.cash else {}
        self.price.update({r[0]: r[2] for r in rows if r[2] is not None})
        self.items = [i for i in list(dict.fromkeys([*self.have, *self.h.by])) if self.h.alive(i)]
        self.kept = [i for i in self.items if i in self.have]
        self.one = len(p.where.get("item", [])) == 1
        self.span()

    # ---------- the period ----------

    def span(self, size=12):
        """months, and what part of each is meant"""
        p, now, low = self.p, self.now, self.p.extra.get("low", "")
        n0, self.day = no(self.d.today), None
        self.given = bool(p.times)
        if f := feast(low, self.d.today):
            m = no(f[1])
            self.feast, self.given = f, True
            return self.set([m])
        self.feast = None
        rest = re.search(r"\b(?:till|until|upto|up to|tak|before|by (?:the )?(?:end|next|coming|jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)\w*)\b|तक", low)
        if not p.times and (m := re.search(r"\b(\d{1,2}|two|three|four|six|do|teen|char|chhe|che) (?:months?|mahin\w*|maheen\w*)\b|(\d{1,2}) (?:महीन|माह)", low)):
            n = m[1] or m[2]
            self.given = True
            return self.set(list(range(n0, n0 + min(12, int(n) if n.isdigit() else {"two": 2, "three": 3, "four": 4, "six": 6, "do": 2, "teen": 3, "char": 4}.get(n, 6)))))
        if not p.times and re.search(r"\b(?:a|one|1|whole|full|entire|ek|poore|pure) (?:year|saal)\b|एक साल|पूरे साल|साल भर|\bsaal bhar\b|\bfor the year\b", low):
            self.given = True
            return self.set(list(range(n0, n0 + 12)))
        for t in p.times:
            a, b = t["from"], t["to"]
            if b is None:
                continue
            if t["size"] == "year":
                if b >= self.d.today:
                    a0 = max(n0, no(a or self.d.today))
                    # "How much more this year?" ends with the year; without such a word the next 12 months are more useful
                    left = re.search(r"\b(?:more|left|remaining|rest|aur|still|baki|end)\b|और|बाकी", low) or rest or t["label"] and len(t["label"]) == 4
                    return self.set(list(range(a0, (no(b) if left or a > self.d.today else a0 + 11) + 1))[:12])
                continue
            m0, m1 = no(a) if a and not rest else n0, no(b)
            while m1 < n0 or b < self.d.today:
                m1, b = m1 + 12, f"{int(b[:4]) + 1}{b[4:]}"
                m0 = m0 + 12 if a and not rest else m0
            days = (date.fromisoformat(b.replace("-02-29", "-02-28")) - date.fromisoformat(a)).days + 1 if a and a >= self.d.today else 99
            if days < 21:       # a week or a few days: a part of the month; a single day cannot be guessed
                s, e = date.fromisoformat(a), max(date.fromisoformat(b), date.fromisoformat(a) + timedelta(6))
                self.day = (s, e)
                part = {}
                while s <= e:
                    m = no(s.isoformat())
                    part[m] = part.get(m, 0) + 1 / calendar.monthrange(s.year, s.month)[1]
                    s += timedelta(1)
                return self.set(sorted(part), part)
            return self.set(list(range(max(m0, n0), m1 + 1))[:12])
        self.set(list(range(n0, n0 + size)))

    def set(self, months, part=None):
        self.months, self.part = months or [self.h.now], part or {}

    def label(self, months=None) -> str:
        if self.day and months is None:
            return f"{self.me.day(self.day[0].isoformat())} – {self.me.day(self.day[1].isoformat())}"
        ms = months or self.months
        s = self.me.name("month", name(ms[0])) + (f" – {self.me.name('month', name(ms[-1]))}" if len(ms) > 1 else "")
        if self.feast and months is None:
            s = f"{self.feast[0].title()} ({self.me.day(self.feast[1])})"
        return s

    # ---------- the figures ----------

    def usual(self, i, m, h=None, whole=False):
        """What usually goes out in the month; of the running month only what is still to come."""
        h = h or self.h
        x = h.usual(i, m, h.now) * self.k
        if whole:
            return x
        if m in self.part:
            return x * self.part[m]
        return max(0, x - h.by.get(i, {}).get(m, 0)) if m == h.now else x

    def safe(self, i, m, h=None):
        h = h or self.h
        x = max(h.least(i, m, h.now) * self.k, 0)
        if m in self.part:
            return x * self.part[m]
        return max(0, x - h.by.get(i, {}).get(m, 0)) if m == h.now else x

    k = 1       # "what if it doubles"

    def need(self, i, months=None, h=None):
        """(usually needed, needed if one of the months is a heavy one)"""
        ms = months if months is not None else self.months
        u = [self.usual(i, m, h) for m in ms]
        s = [self.safe(i, m, h) for m in ms]
        return sum(u), sum(u) + max([b - a for a, b in zip(u, s)] + [0])

    def start(self, i):
        """Stock on the first day of the period, if nothing is bought until then."""
        before = range(self.h.now, self.months[0])
        return max(0, self.have.get(i, 0) - sum(self.usual(i, m, self.all) for m in before))

    def buy(self, i):
        """How much is missing for the period, a heavy month included."""
        x = self.need(i, h=self.all)[1] - self.start(i)
        return nice(x) if x > .5 else 0

    def ends(self, i, heavy=False):
        """The month in which the stock is used up, as a number; None if it lasts two years."""
        x = self.have.get(i, 0)
        for m in range(self.h.now, self.h.now + 24):
            x -= self.usual(i, m, self.all) if not heavy else self.safe(i, m, self.all)
            if x < -.5 or x <= 0 and self.have.get(i, 0) <= 0:
                return m
        return None

    def worth(self, i, n):
        return n * (self.price.get(i) or 0)

    # ---------- words ----------

    def f(self, n) -> str:
        from .answer import num
        return num(round(n))

    def rs(self, n) -> str:
        """Rs. 8.3 lakh: read at a glance, and it does not look more exact than it is."""
        t = self.t
        for size, en, hi in ((1e7, "crore", "करोड़"), (1e5, "lakh", "लाख"), (1e3, "thousand", "हजार")):
            if n >= size * .995:
                x = f"{n / size:.1f}".rstrip("0").rstrip(".") if n < 20 * size and size > 1e3 else f"{n / size:.0f}"
                return t(f"Rs. {x} {en}", f"रु. {x} {hi}")
        return t("Rs. ", "रु. ") + self.f(n)

    def item(self, i):
        return self.me.name("item", i)

    def who(self) -> str:
        """What the answer is about, for the first line."""
        n = self.p.where
        return self.me.of({k: v for k, v in n.items()}) if n else ""

    def month(self, m):
        return self.me.name("month", name(m))

    def trust(self, items=None) -> str:
        """In one sentence, how often it came true."""
        r = [self.all.tried(i) for i in (items or self.items)]
        n, ok = sum(x[0] for x in r), sum(x[1] for x in r)
        if n < 3:
            return self.t("This is only a rough guess, because there are few old entries.", "यह सिर्फ मोटा अंदाजा है, क्योंकि पुरानी एंट्री कम हैं।")
        return self.t(f"This is a guess from the same months of earlier years. Tested on the last two years, the higher figure was enough {round(10 * ok / n)} times out of 10.", f"यह पिछले सालों के इन्हीं महीनों से लगाया अंदाजा है। पिछले दो साल पर जांचा: 10 में से {round(10 * ok / n)} बार बड़ी संख्या काफी रही।")

    def next(self, *q):
        """Questions that can be asked with one press."""
        if self.p.extra.get("ask") not in ("how", "sure", "price", "people", "extra"):
            q = (*q[:3], self.t("How did you calculate this?", "यह कैसे निकाला?"))
        self.me.out["next"] = [x for x in q if x and x.strip(" ?").lower() != (self.p.text or "").strip(" ?").lower()][:4]

    def nothing(self):
        me, t, h, lines = self.me, self.t, self.h, []
        for i in (self.p.where.get("item") or [])[:6]:
            v = h.by.get(i, {})
            if v:
                top = max(v, key=v.get)
                lines.append(t(f"- {i}: last given in {self.month(max(v))}. The biggest month was {self.month(top)} with {self.f(v[top])}.", f"- {self.item(i)}: आखिरी बार {self.month(max(v))} में दिया। सबसे बड़ा महीना {self.month(top)} था, {self.f(v[top])}।"))
            if i in self.have:
                lines.append(t(f"- {i}: {self.f(self.have[i])} in stock now.", f"- {self.item(i)}: अभी स्टॉक में {self.f(self.have[i])}।"))
        return me.say(t("I cannot make an honest guess here, because nothing of this was given in the last two years.", "यहां सही अंदाजा नहीं लगा सकता, क्योंकि पिछले दो साल में इसमें से कुछ नहीं दिया गया।"), *lines)

    # ---------- the answers ----------

    def run(self):
        what = self.p.extra.get("ask") or "overview"
        me, t = self.me, self.t
        if me.info.get("own"):
            me.out["denied"] = True
            return me.say(t("You do not have the right to see this. Please ask your manager.", "आपको यह देखने का अधिकार नहीं है। कृपया अपने मैनेजर से पूछें।"))
        if what in ("enough", "buy", "out", "left", "extra", "people", "what_if") and not self.d.has("stock"):
            me.out["denied"] = True
            return me.say(t("You do not have the right to see the stock. Please ask your manager.", "आपको स्टॉक देखने का अधिकार नहीं है। कृपया अपने मैनेजर से पूछें।"))
        if what == "money" and not self.cash:
            me.out["denied"] = True
            return me.say(t("You do not have the right to see amounts in rupees.", "आपको रुपये में रकम देखने का अधिकार नहीं है।"))
        if not self.items and not (what == "enough" and self.p.extra.get("number") and self.have) and what not in ("place", "docs", "sure", "people", "extra", "left", "price"):
            return self.for_place() if "place" in self.p.where and self.h.by else self.nothing()
        return getattr(self, "do_" + what)()

    def do_enough(self):
        me, t, p = self.me, self.t, self.p
        n = p.extra.get("number")
        ms = list(range(self.h.now, self.months[-1] + 1)) if self.given else [self.h.now, self.h.now + 1, self.h.now + 2]
        span = t("until the end of ", "") + self.month(ms[-1]) + t("", " के अंत तक")
        if self.day or self.feast:
            span = t("for ", "") + self.label() + t("", " के लिए")
        kept = self.kept or [i for i in self.have]
        named = [i for i in p.where.get("item", []) if i in self.have]
        if self.one and named or n and named:
            i, nm = " + ".join(named), " + ".join(map(self.item, named))
            have = sum(self.have[x] for x in named)
            u, s = (sum(z) for z in zip(*(self.need(x, ms, self.all) if self.all.alive(x) else (0, 0) for x in named)))
            if n:
                me.out["value"] = have - n
                if have < n:
                    lines = [t(f"**No. {i}:** {'only ' + self.f(have) if have else 'none'} in stock. For {self.f(n)} you need **{self.f(n - have)}** more.", f"**नहीं। {nm}:** स्टॉक में {'सिर्फ ' + self.f(have) + ' हैं' if have else 'कुछ नहीं है'}। {self.f(n)} के लिए **{self.f(n - have)}** और चाहिए।")]
                    u > 1 and lines.append(t(f"About {self.f(nice(u))} are usually given {span} anyway. To have enough for both, get about **{self.f(nice(n + u - have))}**.", f"{span} आम तौर पर करीब {self.f(nice(u))} वैसे भी दिए जाते हैं। दोनों के लिए करीब **{self.f(nice(n + u - have))}** मंगाएं।"))
                    price = self.price.get(named[0])
                    self.cash and price and len(named) == 1 and lines.append(t(f"The {self.f(n - have)} missing ones cost about {self.rs((n - have) * price)}.", f"कम पड़ रहे {self.f(n - have)} का खर्च करीब {self.rs((n - have) * price)}।"))
                else:
                    left = have - n
                    lines = [t(f"**Yes. {i}:** {self.f(have)} in stock. After giving {self.f(n)}, **{self.f(left)}** are left.", f"**हां। {nm}:** स्टॉक में {self.f(have)} हैं। {self.f(n)} देने के बाद **{self.f(left)}** बचेंगे।")]
                    lines.append(t(f"About {self.f(nice(u))} more are usually needed {span}, ", f"{span} आम तौर पर करीब {self.f(nice(u))} और लगते हैं, ") + (t("and that is covered too.", "वह भी पूरा हो जाएगा।") if left >= u else t(f"so get about **{self.f(nice(u - left))}** new ones.", f"इसलिए करीब **{self.f(nice(u - left))}** नए मंगाएं।")) if u > 1 else "")
            else:
                me.out["value"] = have
                more = t(f"{self.f(have)} in stock. About {self.f(nice(u))} are usually needed {span}, up to {self.f(nice(s))} if many ask.", f"स्टॉक में {self.f(have)}। {span} आम तौर पर करीब {self.f(nice(u))} लगते हैं, ज्यादा मांग हो तो {self.f(nice(s))} तक।")
                if have >= s:
                    lines = [t(f"**Yes, the stock of {i} is enough** {span}.", f"**हां, {nm} का स्टॉक {span} काफी है।**"), more]
                elif have >= u:
                    lines = [t(f"**Probably yes, but it can get short.** {i}, {span}:", f"**शायद हां, पर कम पड़ सकता है।** {nm}, {span}:"), more, t(f"To be safe, get about **{self.f(nice(s - have))}** more.", f"पक्का करने के लिए करीब **{self.f(nice(s - have))}** और मंगाएं।")]
                else:
                    lines = [t(f"**No, the stock of {i} is not enough** {span}.", f"**नहीं, {nm} का स्टॉक {span} काफी नहीं है।**"), more, t(f"Get about **{self.f(nice(s - have))}** more.", f"करीब **{self.f(nice(s - have))}** और मंगाएं।")]
                lines.append(self.trust(named))
            i, nm = named[0], self.item(named[0])
            self.next(t(f"When will {i} finish?", f"{nm} का स्टॉक कब खत्म होगा?"), t(f"Forecast of {i} for next 6 months", f"अगले 6 महीने का {nm} का अनुमान"), t("Is the stock of all items enough?", "क्या सभी सामान का स्टॉक काफी है?"))
            me.link("stock")
            return me.say(*lines)
        if not kept:
            return self.nothing()
        rows = []
        for i in kept:
            u, s = self.need(i, ms, self.all)
            x = self.have[i]
            rows.append((i, x, nice(u), nice(s), nice(s - x) if s > x + .5 else 0, 0 if x < u else 1 if x < s else 2))
        no_, maybe, yes = ([r for r in rows if r[5] == k] for k in (0, 1, 2))
        me.out["value"] = [[r[0], r[4]] for r in rows]
        who = (self.who() + ": ") if p.where else ""
        lines = [t(f"**{who}{'No, not for everything.' if no_ else 'Probably yes, but some can get short.' if maybe else 'Yes, the stock is enough.'}** Looked at {span}:", f"**{who}{'नहीं, सबके लिए काफी नहीं है।' if no_ else 'शायद हां, पर कुछ कम पड़ सकता है।' if maybe else 'हां, स्टॉक काफी है।'}** {span} देखा:")]
        if no_:
            lines.append(t("**Not enough:**", "**कम है:**"))
            lines += [t(f"- {r[0]}: {self.f(r[1])} in stock, about {self.f(r[2])} needed. Get about **{self.f(r[4])}**.", f"- {self.item(r[0])}: स्टॉक में {self.f(r[1])}, करीब {self.f(r[2])} चाहिए। करीब **{self.f(r[4])}** मंगाएं।") for r in sorted(no_, key=lambda r: r[1] / max(1, r[2]))[:10]]
        if maybe:
            lines.append(t("**Can get short if many ask:** ", "**ज्यादा मांग हो तो कम पड़ सकता है:** ") + ", ".join(self.item(r[0]) for r in maybe) + ".")
        if yes:
            lines.append(t("**Enough:** ", "**काफी है:** ") + ", ".join(self.item(r[0]) for r in yes) + ".")
        lines.append(self.trust(kept))
        me.table(t("Is it enough? ", "क्या काफी है? ") + span, [(self.WORD["item"][me.hi], "text"), (t("In stock", "स्टॉक में"), "qty"), (t("Usually needed", "आम तौर पर चाहिए"), "qty"), (t("If many ask", "ज्यादा मांग हो तो"), "qty"), (t("Get", "मंगाएं"), "qty")], [(self.item(r[0]), *r[1:4], r[4] or None) for r in rows])
        self.next(t("What should we buy and what will it cost?", "क्या खरीदना है और कितना खर्च होगा?"), t("Which items will finish first?", "कौन सा सामान सबसे पहले खत्म होगा?"), t("Which items should we not buy?", "कौन सा सामान नहीं मंगाना है?"))
        me.link("stock")
        return me.say(*lines)

    def do_out(self):
        me, t = self.me, self.t
        kept = [i for i in self.kept]
        if not kept:
            return self.nothing()
        if len(kept) == 1:
            i = kept[0]
            a, b, x = self.ends(i), self.ends(i, True), self.have[i]
            me.out["value"] = name(a) if a else None
            if x <= 0:
                lines = [t(f"**{i}: already finished.** There is none in stock.", f"**{self.item(i)}: स्टॉक खत्म हो चुका है।**")]
            elif a is None:
                lines = [t(f"**The stock of {i} lasts more than two years**, if as much is given as in earlier years.", f"**{self.item(i)} का स्टॉक दो साल से ज्यादा चलेगा**, अगर पिछले सालों जितना ही दिया जाए।"), t(f"{self.f(x)} are in stock now.", f"अभी स्टॉक में {self.f(x)} हैं।")]
            else:
                lines = [t(f"**The stock of {i} will probably be finished in {self.month(a)}.**", f"**{self.item(i)} का स्टॉक शायद {self.month(a)} में खत्म होगा।**"), t(f"{self.f(x)} are in stock now.", f"अभी स्टॉक में {self.f(x)} हैं।") + (t(f" If many ask, it can already happen in {self.month(b)}.", f" ज्यादा मांग हो तो {self.month(b)} में ही खत्म हो सकता है।") if b is not None and b < a else "")]
            if a is not None:
                o = max(self.h.now, a - 1)
                self.set(list(range(max(self.h.now, a), max(self.h.now, a) + 3)))
                q = self.buy(i)
                lines.append((t("**Order now**", "**अभी मंगाएं**") if o == self.h.now else t(f"Order by the beginning of **{self.month(o)}**", f"**{self.month(o)}** की शुरुआत तक मंगाएं")) + (t(f", about **{self.f(q)}** for {self.label()}.", f", {self.label()} के लिए करीब **{self.f(q)}**।") if q else "."))
            lines.append(self.trust([i]))
            self.next(t(f"How many {i} should we buy for the next 3 months?", f"अगले 3 महीने के लिए {self.item(i)} कितना मंगाना है?"), t(f"Minimum and maximum stock of {i} for each month", f"{self.item(i)} का हर महीने का न्यूनतम और अधिकतम स्टॉक"), t("Which items will finish first?", "कौन सा सामान सबसे पहले खत्म होगा?"))
            me.link("stock")
            return me.say(*lines)
        rows = sorted(((i, self.have[i], self.ends(i), self.ends(i, True)) for i in kept), key=lambda r: (r[1] > 0, r[2] or 10 ** 6, r[3] or 10 ** 6))
        me.out["value"] = [[r[0], name(r[2]) if r[2] else None] for r in rows]
        gone = [r for r in rows if r[1] <= 0]
        end = self.months[-1] if self.given else self.h.now + 5
        soon = [r for r in rows if r[1] > 0 and r[2] is not None and r[2] <= end]
        later = [r for r in rows if r[1] > 0 and (r[2] is None or r[2] > end)]
        lines = [t("**This is how long the stock will last, if nothing new is bought:**", "**अगर नया कुछ न खरीदें, तो स्टॉक इतना चलेगा:**")]
        gone and lines.append(t("- Already finished: ", "- खत्म हो चुका: ") + ", ".join(f"**{self.item(r[0])}**" for r in gone))
        for m in sorted({r[2] for r in soon}):
            lines.append(t(f"- Finished in {self.month(m)}: ", f"- {self.month(m)} में खत्म: ") + ", ".join(f"**{self.item(r[0])}** ({t('now', 'अभी')} {self.f(r[1])})" for r in soon if r[2] == m))
        later and lines.append(t("- Lasts longer: ", "- इससे ज्यादा चलेगा: ") + ", ".join(self.item(r[0]) for r in later))
        lines.append(self.trust(kept))
        never = t("more than 2 years", "2 साल से ज्यादा")
        me.table(t("How long the stock will last", "स्टॉक कब तक चलेगा"), [(self.WORD["item"][me.hi], "text"), (t("In stock", "स्टॉक में"), "qty"), (t("Finished in", "कब खत्म"), "text"), (t("If many ask", "ज्यादा मांग हो तो"), "text")], [(self.item(r[0]), r[1], self.month(r[2]) if r[2] else never, self.month(r[3]) if r[3] else never) for r in rows])
        self.next(t("What should we buy and what will it cost?", "क्या खरीदना है और कितना खर्च होगा?"), t("Is our stock enough for next month?", "क्या अगले महीने के लिए स्टॉक काफी है?"), t("Which items should we not buy?", "कौन सा सामान नहीं मंगाना है?"))
        me.link("stock")
        return me.say(*lines)

    def do_buy(self):
        me, t = self.me, self.t
        if not self.given:
            self.set(list(range(self.h.now, self.h.now + 3)))
        bad = [i for i in self.kept if self.odd(i)]
        rows = [(i, self.have[i], self.buy(i)) for i in self.kept]
        need = [r for r in rows if r[2]]
        me.out["value"] = [[r[0], r[2]] for r in rows]
        if len(self.kept) == 1:
            i, x, q = rows[0]
            lines = [t(f"**{i}: buy about {self.f(q)}** for {self.label()}.", f"**{self.item(i)}: करीब {self.f(q)} मंगाएं**, {self.label()} के लिए।") if q else t(f"**No need to buy {i}** for {self.label()}.", f"{self.label()} के लिए **{self.item(i)} मंगाने की जरूरत नहीं**।")]
            u, s = self.need(i, h=self.all)
            lines.append(t(f"{self.f(x)} are in stock. About {self.f(nice(u))} are usually given in this time, up to {self.f(nice(s))} if many ask.", f"स्टॉक में {self.f(x)} हैं। इस समय में आम तौर पर करीब {self.f(nice(u))} दिए जाते हैं, ज्यादा मांग हो तो {self.f(nice(s))} तक।"))
            if self.cash and q and self.price.get(i):
                lines.append(t(f"It will cost about **{self.rs(self.worth(i, q))}** (Rs. {self.f(self.price[i])} each).", f"खर्च करीब **{self.rs(self.worth(i, q))}** (एक का रु. {self.f(self.price[i])})।"))
            m = self.ends(i)
            lines.append(t("Order it now.", "अभी मंगाएं।") if q and m is not None and m <= self.h.now + 1 else t(f"Order it by the beginning of {self.month(m - 1)}.", f"{self.month(m - 1)} की शुरुआत तक मंगाएं।") if q and m else "")
            bad and lines.append(t("Careful: this item is given very irregularly. Ask before you order much.", "ध्यान दें: यह सामान नियमित नहीं दिया जाता। ज्यादा मंगाने से पहले पूछ लें।"))
            lines.append(self.trust([i]))
            self.next(t(f"When will {i} finish?", f"{self.item(i)} का स्टॉक कब खत्म होगा?"), t(f"How many {i} should we buy for next year?", f"अगले साल के लिए {self.item(i)} कितना खरीदना है?"), t("What should we buy now?", "अभी क्या क्या मंगाना है?"))
            me.link("stock")
            return me.say(*lines)
        if not rows:
            return self.nothing()
        firm = sorted((r for r in need if r[0] not in bad), key=lambda r: -self.worth(r[0], r[2]) if self.cash else r[1] / max(1, r[2]))
        total = sum(self.worth(i, q) for i, _, q in firm)
        lines = [t(f"**Buy these for {self.label()}:**", f"**{self.label()} के लिए यह खरीदें:**") if firm else t(f"**Nothing has to be bought for {self.label()}.**", f"**{self.label()} के लिए कुछ खरीदने की जरूरत नहीं।**")]
        lines += [f"- {self.item(i)}: " + t(f"about **{self.f(q)}**", f"करीब **{self.f(q)}**") + (f", {self.rs(self.worth(i, q))}" if self.cash and self.price.get(i) else "") + t(f" ({self.f(x)} in stock)", f" (स्टॉक में {self.f(x)})") for i, x, q in firm[:12]]
        if self.cash and total:
            lines.append(t(f"Together about **{self.rs(total)}**.", f"कुल करीब **{self.rs(total)}**।"))
        none = [r[0] for r in rows if not r[2]]
        none and firm and lines.append(t("Enough in stock: ", "स्टॉक में काफी है: ") + ", ".join(map(self.item, none)) + ".")
        ask = [i for i, _, q in need if i in bad]
        ask and lines.append(t("Ask before you order, they are given irregularly: ", "मंगाने से पहले पूछ लें, ये नियमित नहीं दिए जाते: ") + ", ".join(map(self.item, ask)) + ".")
        lines.append(self.trust([r[0] for r in firm] or None))
        me.table(t("To buy for ", "खरीदना है: ") + self.label(), [(self.WORD["item"][me.hi], "text"), (t("In stock", "स्टॉक में"), "qty"), (t("Needed", "चाहिए"), "qty"), (t("Buy", "खरीदें"), "qty")] + ([(t("Cost, Rs.", "खर्च, रु."), "money")] if self.cash else []), [(self.item(i), x, nice(self.need(i, h=self.all)[1]), q or None, *([self.worth(i, q) or None] if self.cash else [])) for i, x, q in rows])
        self.next(t("What should we buy for the next 6 months?", "अगले 6 महीने के लिए क्या खरीदना है?"), t("Which items should we not buy?", "कौन सा सामान नहीं मंगाना है?"), t("What if donation increases by 20 percent?", "अगर दान 20 प्रतिशत बढ़ जाए तो?"))
        me.link("stock")
        return me.say(*lines)

    def odd(self, i):
        x = self.all.tried(i)
        return bool(x[2]) and x[3] < .6 * x[2] and (x[1] < .6 * x[0] or x[0] < 4)

    def do_what_if(self):
        me, t = self.me, self.t
        k = factor(self.p.extra.get("low", "")) or 1
        if not self.given:
            self.set(list(range(self.h.now, self.h.now + 3)))
        firm = [i for i in self.kept if not self.odd(i)] or self.kept
        if not firm:
            return self.nothing()
        a = {i: self.buy(i) for i in firm}
        n0 = sum(self.need(i)[0] for i in self.items)
        self.k = k
        b = {i: self.buy(i) for i in firm}
        n1 = sum(self.need(i)[0] for i in self.items)
        me.out["value"] = [[i, b[i]] for i in firm]
        how = t("twice as much", "दोगुना") if k == 2 else t("three times as much", "तीन गुना") if k == 3 else t("half as much", "आधा") if k == .5 else t(f"{abs(round(100 * k - 100))}% {'more' if k > 1 else 'less'}", f"{abs(round(100 * k - 100))}% {'ज्यादा' if k > 1 else 'कम'}")
        lines = [t(f"**If {how} is given** in {self.label()}:", f"**अगर {self.label()} में {how} दिया जाए:**"), t(f"- About {self.f(nice(n1))} pieces will be needed, instead of about {self.f(nice(n0))}.", f"- करीब {self.f(nice(n1))} नग चाहिए होंगे, {self.f(nice(n0))} की जगह।")]
        if self.cash:
            x, y = (sum(self.worth(i, q) for i, q in z.items()) for z in (a, b))
            lines.append(t(f"- Goods for about **{self.rs(y)}** have to be bought, instead of about {self.rs(x)}.", f"- करीब **{self.rs(y)}** का सामान खरीदना होगा, {self.rs(x)} की जगह।"))
        top = sorted((i for i in firm if b[i]), key=lambda i: -self.worth(i, b[i]) if self.cash else -b[i])[:8]
        if top:
            lines.append(t("**Then buy:**", "**तब यह खरीदें:**"))
            lines += [f"- {self.item(i)}: " + t(f"about **{self.f(b[i])}** instead of {self.f(a[i])}", f"{self.f(a[i])} की जगह करीब **{self.f(b[i])}**") for i in top]
        else:
            lines.append(t("The stock is still enough, nothing has to be bought.", "स्टॉक फिर भी काफी है, कुछ खरीदना नहीं पड़ेगा।"))
        lines.append(self.trust(firm))
        me.table(t("To buy for ", "खरीदना है: ") + self.label(), [(self.WORD["item"][me.hi], "text"), (t("In stock", "स्टॉक में"), "qty"), (t("Buy as usual", "आम तौर पर"), "qty"), (t("Buy then", "तब खरीदें"), "qty")], [(self.item(i), self.have[i], a[i] or None, b[i] or None) for i in firm])
        self.next(t("What should we buy now?", "अभी क्या क्या मंगाना है?"), t("Budget for the next 6 months", "अगले 6 महीने का बजट"))
        return me.say(*lines)

    def do_money(self):
        me, t = self.me, self.t
        if not self.given:
            self.set(list(range(self.h.now, self.h.now + 12)))
        per = {m: (sum(self.worth(i, self.usual(i, m)) for i in self.items), sum(self.worth(i, self.safe(i, m)) for i in self.items)) for m in self.months}
        u = sum(v[0] for v in per.values())
        s = sum(self.worth(i, self.need(i)[1]) for i in self.items)
        firm = [i for i in self.kept if not self.odd(i)]
        b = sum(self.worth(i, self.buy(i)) for i in firm)
        me.out["value"] = round(u)
        who = self.who()
        lines = [t(f"**About {self.rs(u)}**" + (f" for {who}" if who else "") + f": goods of this value will probably be given in {self.label()}.", f"**करीब {self.rs(u)}**" + (f", {who}" if who else "") + f": {self.label()} में शायद इतने का सामान दिया जाएगा।"), t(f"If many ask, it can be up to {self.rs(s)}.", f"ज्यादा मांग हो तो {self.rs(s)} तक।") if s > 1.05 * u else ""]
        if "place" not in self.p.where and firm:
            lines.append(t(f"**Money to keep ready for buying: about {self.rs(b)}.** What is already in stock is taken off, a heavy month is included.", f"**खरीदने के लिए करीब {self.rs(b)} तैयार रखें।** जो स्टॉक में है वह घटाया है, ज्यादा मांग वाला महीना जोड़ा है।") if b else t("**Nothing has to be bought for this.** The stock is enough.", "**इसके लिए कुछ खरीदना नहीं है।** स्टॉक काफी है।"))
        if m := re.search(SUM, self.p.extra.get("low", "")):
            x = float(m[1]) * {"l": 1e5, "c": 1e7, "t": 1e3, "h": 1e3, "ल": 1e5, "क": 1e7, "ह": 1e3}[m[2][0]]
            lines.insert(0, t(f"**Yes, {self.rs(x)} should be enough** to buy what is missing.", f"**हां, {self.rs(x)} काफी होंगे**, जो कम है वह खरीदने के लिए।") if x >= b else t(f"**No, {self.rs(x)} will probably not be enough.** About {self.rs(b - x)} more is needed.", f"**नहीं, {self.rs(x)} शायद काफी नहीं होंगे।** करीब {self.rs(b - x)} और चाहिए।"))
        if len(self.months) > 1:
            top = sorted(self.months, key=lambda m: -per[m][0])[:3]
            lines.append(t("The most expensive months: ", "सबसे ज्यादा खर्च वाले महीने: ") + ", ".join(f"{self.month(m)} ({self.rs(per[m][0])})" for m in top if per[m][0]) + ".")
            me.chart("column", t("Expected value of goods given, Rs.", "दिए जाने वाले सामान का अनुमानित मूल्य, रु."), [self.month(m) for m in self.months], {t("Expected", "अनुमान"): [round(per[m][0]) for m in self.months]}, True, True)
        free = [i for i in self.items if not self.price.get(i)]
        free and lines.append(t("Not counted, because no price is entered: ", "गिना नहीं, क्योंकि कीमत नहीं लिखी है: ") + ", ".join(map(self.item, free[:6])) + ".")
        lines.append(self.trust())
        rows = sorted(((i, self.worth(i, self.need(i)[0]), self.worth(i, self.buy(i)) if i in firm else None) for i in self.items), key=lambda r: -r[1])
        me.table(t("Money for ", "खर्च: ") + self.label(), [(self.WORD["item"][me.hi], "text"), (t("Value to be given, Rs.", "दिया जाएगा, रु."), "money")] + ([(t("To buy, Rs.", "खरीदना है, रु."), "money")] if "place" not in self.p.where else []), [(self.item(i), round(a), *([b_ or None] if "place" not in self.p.where else [])) for i, a, b_ in rows if a or b_])
        self.next(t("What should we buy now?", "अभी क्या क्या मंगाना है?"), t("Budget for next year", "अगले साल का बजट"), t("What if donation increases by 20 percent?", "अगर दान 20 प्रतिशत बढ़ जाए तो?"))
        return me.say(*lines)

    def do_overview(self):
        """"Next month?", "forecast": the few things one wants to know first."""
        me, t, p = self.me, self.t, self.p
        if "place" in p.where:
            return self.for_place()
        if not self.given:
            if self.one:
                return self.do_expect()
            self.set(list(range(self.h.now, self.h.now + 3)))
        u = {i: self.need(i)[0] for i in self.items}
        q = sum(u.values())
        v = sum(self.worth(i, n) for i, n in u.items())
        me.out["value"] = [[i, nice(n)] for i, n in u.items()]
        who = self.who()
        lines = [t(f"**What will probably happen in {self.label()}**" + (f", {who}" if who else "") + ":", f"**{self.label()} में शायद क्या होगा**" + (f", {who}" if who else "") + ":"), t(f"- About **{self.f(nice(q))} pieces** will be given", f"- करीब **{self.f(nice(q))} नग** दिए जाएंगे") + (t(f", worth about {self.rs(v)}.", f", मूल्य करीब {self.rs(v)}।") if self.cash and v else t(".", "।"))]
        top = sorted(self.items, key=lambda i: -(self.worth(i, u[i]) if self.cash else u[i]))[:5]
        top = [i for i in top if u[i] >= 1]
        top and lines.append(t("- Needed most: ", "- सबसे ज्यादा चाहिए: ") + ", ".join(f"{self.item(i)} ({self.f(nice(u[i]))})" for i in top) + ".")
        if self.kept:
            ms = list(range(self.h.now, self.months[-1] + 1))
            short = [i for i in self.kept if self.have[i] < self.need(i, ms, self.all)[0]]
            lines.append(t("- **Will not be enough, if nothing is bought:** ", "- **कम पड़ेगा, अगर कुछ न खरीदें:** ") + ", ".join(map(self.item, short)) + "." if short else t("- The stock is enough for this.", "- इसके लिए स्टॉक काफी है।"))
        if not q:
            lines = [t(f"**Nothing is expected in {self.label()}**, because nothing was given in this month in earlier years.", f"**{self.label()} में कुछ दिए जाने का अनुमान नहीं**, क्योंकि पिछले सालों में इस महीने कुछ नहीं दिया गया।")]
        lines.append(self.trust())
        me.table(t("Expected in ", "अनुमान: ") + self.label(), [(self.WORD["item"][me.hi], "text")] + ([(t("In stock now", "अभी स्टॉक में"), "qty")] if self.have else []) + [(t("Expected", "अनुमान"), "qty"), (t("If many ask", "ज्यादा मांग हो तो"), "qty")], [(self.item(i), *([self.have.get(i)] if self.have else []), nice(u[i]), nice(self.need(i)[1])) for i in sorted(self.items, key=lambda i: -u[i])])
        self.next(t("What should we buy and what will it cost?", "क्या खरीदना है और कितना खर्च होगा?"), t("Is our stock enough for next month?", "क्या अगले महीने के लिए स्टॉक काफी है?"), t("Month wise forecast for each item", "हर सामान का महीने के हिसाब से अनुमान"), t("Which place will need the most next month?", "अगले महीने किस जगह को सबसे ज्यादा चाहिए?"))
        return me.say(*lines)

    def do_expect(self):
        if "place" in self.p.where:
            return self.for_place()
        low = self.p.extra.get("low", "")
        g = next((k for k, r in (("department", r"\bdepartments?\b|vibhag|विभाग"), ("category", r"\bcategor|\btypes?\b|shreni|श्रेणी"), ("place", r"\b(?:places?|jagah)\b|जगह")) if re.search(r, low) and k not in self.p.where), None)
        if g:
            return self.groups(g)
        if self.day and self.one:
            return self.few()
        if len(self.months) == 1 and len(self.items) > 1:
            return self.do_overview()
        return plan.show(self, False)

    def few(self):
        """One item in a week or a few days"""
        me, t, i = self.me, self.t, self.items[0]
        u, s = self.need(i)
        me.out["value"] = nice(u)
        self.next(t(f"Forecast of {i} for next 6 months", f"अगले 6 महीने का {self.item(i)} का अनुमान"))
        return me.say(t(f"**{i}: about {self.f(nice(u))}** will probably be needed in {self.label()}, up to {self.f(nice(s))} if many ask.", f"**{self.item(i)}: करीब {self.f(nice(u))}** चाहिए, {self.label()} में, ज्यादा मांग हो तो {self.f(nice(s))} तक।"), t("It is the share of a whole month. For a few days it can easily be different.", "यह पूरे महीने का हिस्सा है। कुछ दिनों में आसानी से फर्क हो सकता है।"), self.trust([i]))

    def do_levels(self):
        return plan.show(self, True)

    def groups(self, g):
        """Expected by department, category or place."""
        me, t = self.me, self.t
        if not self.given:
            self.set(list(range(self.h.now, self.h.now + 3)))
        col = "SUM(value)" if self.cash else "SUM(quantity)"
        h = plan.Months(self.d, self.d.today, self.w, self.a, g, col)
        say = self.rs if self.cash else self.f
        skip = lambda k: k in (None, "", "Not recorded")
        rows = sorted(((k, sum(self.usual(k, m, h) for m in self.months)) for k in h.by if not skip(k)), key=lambda r: -r[1])
        rows = [r for r in rows if r[1] >= 1]
        me.out["value"] = [[k, round(n)] for k, n in rows]
        title = t("Expected in ", "अनुमान: ") + self.label()
        if not rows:
            return me.say(t(f"Nothing can be guessed for {self.label()}: in earlier years nothing was entered with a name in this time.", f"{self.label()} के लिए अंदाजा नहीं लग सकता: पिछले सालों में इस समय नाम के साथ कुछ नहीं लिखा गया।"))
        what = {"place": t("places that will probably need the most", "जिन जगहों को शायद सबसे ज्यादा चाहिए"), "department": t("expected by department", "विभाग के हिसाब से अनुमान"), "category": t("expected by category", "श्रेणी के हिसाब से अनुमान")}[g]
        lines = [f"**{self.label()}: {what}**"] + [f"- {me.name(g, k)}: " + t("about ", "करीब ") + f"**{say(n)}**" for k, n in rows[:8]]
        if g == "place":
            lines.append(t("It only says who got goods in the same months of earlier years. A place that asks for the first time is not in it.", "यह सिर्फ बताता है कि पिछले सालों के इन्हीं महीनों में किसे सामान मिला। जो जगह पहली बार मांगे, वह इसमें नहीं है।"))
        else:
            lines.append(self.trust())
        me.table(title, [(self.WORD[g][me.hi], "text"), (t("Expected, Rs.", "अनुमान, रु.") if self.cash else t("Expected", "अनुमान"), "money" if self.cash else "qty")], [(me.name(g, k), round(n)) for k, n in rows])
        me.chart("bar", title, [me.name(g, k) for k, _ in rows[:10]], {t("Expected", "अनुमान"): [round(n) for _, n in rows[:10]]}, self.cash)
        self.next(t("Where can we donate next month?", "अगले महीने कहां दान कर सकते हैं?") if g == "place" else t("Forecast for the next 6 months", "अगले 6 महीने का अनुमान"), t("What should we buy now?", "अभी क्या क्या मंगाना है?"))
        return me.say(*lines)

    def do_place(self):
        return self.groups("place")

    def for_place(self):
        """What one place will need. Places are irregular, so its whole year is told too."""
        me, t, h = self.me, self.t, self.h
        who = self.who()
        total = {}
        for i, v in h.by.items():
            for m, q in v.items():
                total[m] = total.get(m, 0) + q
        if not total:
            return me.say(t(f"{who} has got nothing until now, so there is nothing to guess from.", f"{who} को अब तक कुछ नहीं दिया गया, इसलिए अंदाजे का आधार नहीं है।"))
        if not self.given:
            self.set(list(range(h.now, h.now + 12)))
        u = {i: self.need(i)[0] for i in self.items}
        u = {i: n for i, n in sorted(u.items(), key=lambda r: -r[1]) if n >= 1}
        last = [sum(q for m, q in total.items() if h.now - 12 * (k + 1) <= m < h.now - 12 * k) for k in range(3)]
        q = sum(u.values())
        me.out["value"] = [[i, nice(n)] for i, n in u.items()]
        if q:
            lines = [t(f"**{who} will probably need about {self.f(nice(q))} pieces** in {self.label()}:", f"**{who} को {self.label()} में शायद करीब {self.f(nice(q))} नग चाहिए:**")] + [f"- {self.item(i)}: " + t("about ", "करीब ") + f"**{self.f(nice(n))}**" for i, n in list(u.items())[:8]]
            me.table(f"{who}, {self.label()}", [(self.WORD["item"][me.hi], "text"), (t("Expected", "अनुमान"), "qty")], [(self.item(i), nice(n)) for i, n in u.items()])
        else:
            lines = [t(f"**Nothing is expected for {who}** in {self.label()}, because it got nothing in this time in earlier years.", f"**{who} के लिए {self.label()} में कुछ अनुमान नहीं**, क्योंकि पिछले सालों में इस समय उसे कुछ नहीं दिया गया।")]
        lines.append(t(f"Given in the last three years: {self.f(last[2])}, {self.f(last[1])} and {self.f(last[0])} pieces (the newest last).", f"पिछले तीन साल में दिया: {self.f(last[2])}, {self.f(last[1])} और {self.f(last[0])} नग (सबसे नया आखिर में)।"))
        lines.append(t(f"The last time was {self.month(max(total))}.", f"आखिरी बार {self.month(max(total))} में दिया।"))
        lines.append(t("For a single place this is only a hint. Please ask the place itself.", "एक जगह के लिए यह सिर्फ इशारा है। कृपया उस जगह से पूछ लें।"))
        self.next(t("Which place will need the most next month?", "अगले महीने किस जगह को सबसे ज्यादा चाहिए?"), t("Where can we donate next month?", "अगले महीने कहां दान कर सकते हैं?"))
        return me.say(*lines)

    def do_docs(self):
        me, t = self.me, self.t
        if not self.given:
            self.set(list(range(self.h.now, self.h.now + 12)))
        h = plan.Months(self.d, self.d.today, self.w, self.a, "'all'", "COUNT(DISTINCT id)")
        n = {m: self.usual("all", m, h) for m in self.months}
        q = sum(n.values())
        before = sum(h.by.get("all", {}).get(m - 12 * (1 + (m - 12 >= h.now)), 0) for m in self.months)
        me.out["value"] = round(q)
        lines = [t(f"**About {self.f(max(q, 1) if q else 0)} gate passes** will probably be made in {self.label()}.", f"{self.label()} में शायद **करीब {self.f(max(q, 1) if q else 0)} गेट पास** बनेंगे।"), t(f"A year before there were {self.f(before)}.", f"एक साल पहले {self.f(before)} थे।") if not self.day else ""]
        re.search(r"vehicle|trip|truck|ga+di|गाड़", self.p.extra.get("low", "")) and lines.append(t("One gate pass is usually one trip of a vehicle.", "एक गेट पास आम तौर पर गाड़ी का एक चक्कर होता है।"))
        if len(self.months) > 1:
            me.chart("column", t("Expected gate passes", "गेट पास का अनुमान"), [self.month(m) for m in self.months], {t("Expected", "अनुमान"): [round(x) for x in n.values()]}, False, True)
        lines.append(t("This is a guess from the same months of earlier years.", "यह पिछले सालों के इन्हीं महीनों से लगाया अंदाजा है।"))
        self.next(t("How many pieces will be given next month?", "अगले महीने कितने नग दिए जाएंगे?"), t("Which month will be the busiest?", "किस महीने में सबसे ज्यादा जरूरत होगी?"))
        return me.say(*lines)

    def do_busy(self):
        me, t = self.me, self.t
        if not self.given or len(self.months) < 2:
            self.set(list(range(self.h.now, self.h.now + 12)))
        v = {m: sum((self.worth(i, self.usual(i, m, whole=True)) if self.cash else self.usual(i, m, whole=True)) for i in self.items) for m in self.months}
        say = self.rs if self.cash else self.f
        top = sorted(v, key=lambda m: -v[m])
        me.out["value"] = [[name(m), round(v[m])] for m in self.months]
        def goods(m):
            return ", ".join(self.item(i) for i in sorted(self.items, key=lambda i: -(self.worth(i, self.usual(i, m, whole=True)) if self.cash else self.usual(i, m, whole=True)))[:3])
        lines = [t(f"**{self.month(top[0])} will probably be the busiest month**, with goods for about {say(v[top[0]])}." if self.cash else f"**{self.month(top[0])} will probably be the busiest month**, with about {say(v[top[0]])} pieces.", f"**{self.month(top[0])} शायद सबसे व्यस्त महीना होगा**, करीब {say(v[top[0]])}" + ("" if self.cash else " नग") + "।"), t(f"Mostly needed then: {goods(top[0])}.", f"तब सबसे ज्यादा चाहिए: {goods(top[0])}।"), t("After it: ", "उसके बाद: ") + ", ".join(f"{self.month(m)} ({say(v[m])})" for m in top[1:4]) + ".", t("The quietest: ", "सबसे शांत: ") + ", ".join(self.month(m) for m in sorted(top[-2:])) + ".", self.trust()]
        me.chart("column", t("Expected", "अनुमान"), [self.month(m) for m in self.months], {t("Expected", "अनुमान"): [round(x) for x in v.values()]}, self.cash, True)
        self.next(t("Minimum and maximum stock for each month", "हर महीने का न्यूनतम और अधिकतम स्टॉक"), t("Budget for the next 12 months", "अगले 12 महीने का बजट"))
        return me.say(*lines)

    def do_trend(self):
        me, t, d = self.me, self.t, self.d
        h = plan.Months(d, d.today, self.w, self.a, "'all'", "SUM(value)" if self.cash else "SUM(quantity)").by.get("all", {})
        say = self.rs if self.cash else self.f
        years = [sum(q for m, q in h.items() if self.h.now - 12 * (k + 1) <= m < self.h.now - 12 * k) for k in (2, 1, 0)]
        me.out["value"] = [round(y) for y in years]
        a, b, c = years
        exp = (a + 2 * b + 3 * c) / 6
        if not b or not c:
            return self.nothing()
        up, up0 = c / b - 1, b / a - 1 if a else 0
        word = lambda x: t("about the same", "लगभग बराबर") if abs(x) < .05 else t(f"{abs(x) * 100:.0f}% {'more' if x > 0 else 'less'}", f"{abs(x) * 100:.0f}% {'ज्यादा' if x > 0 else 'कम'}")
        both = up * up0 > 0 and min(abs(up), abs(up0)) > .05
        head = (t("**It is going up, year after year.**", "**यह हर साल बढ़ रहा है।**") if up > 0 else t("**It is going down, year after year.**", "**यह हर साल घट रहा है।**")) if both else t("**It goes up and down, there is no clear direction.**", "**यह कभी बढ़ता है, कभी घटता है, कोई साफ दिशा नहीं है।**")
        p = lambda k: f"{self.month(self.h.now - 12 * (k + 1))} – {self.month(self.h.now - 12 * k - 1)}"
        lines = [head, *(f"- {p(2 - k)}: {say(y)}" + (f" ({word(y / years[k - 1] - 1)})" if k and years[k - 1] else "") for k, y in enumerate(years)), t(f"For the next 12 months expect about **{say(exp)}**, if it goes on as in these years.", f"अगले 12 महीनों में करीब **{say(exp)}** मानें, अगर ऐसा ही चलता रहा।"), t("Whether it really rises or falls depends on your decisions and on who asks. The register cannot know that.", "यह सच में बढ़ेगा या घटेगा, यह आपके फैसलों और मांगने वालों पर है। रजिस्टर यह नहीं जान सकता।")]
        me.chart("column", t("Given in 12 months", "12 महीनों में दिया"), [p(k) for k in (2, 1, 0)], {t("Given", "दिया"): [round(y) for y in years]}, self.cash, True)
        self.next(t("Budget for next year", "अगले साल का बजट"), t("What if donation increases by 20 percent?", "अगर दान 20 प्रतिशत बढ़ जाए तो?"), t("Which month will be the busiest?", "किस महीने में सबसे ज्यादा जरूरत होगी?"))
        return me.say(*lines)

    def do_left(self):
        me, t = self.me, self.t
        end = self.months[-1] if self.given else self.h.now + (3 - self.now.month) % 12      # the end of the financial year
        ms = list(range(self.h.now, end + 1))
        rows = []
        for i, x in self.have.items():
            u, s = self.need(i, ms, self.all) if self.all.alive(i) else (0, 0)
            rows.append((i, x, min(x, nice(max(0, x - u))), min(x, nice(max(0, x - s)))))
        me.out["value"] = [[r[0], r[2]] for r in rows]
        at = self.month(end)
        new = t("This is without new purchases.", "इसमें नई खरीद नहीं जोड़ी है।")
        if len(rows) == 1:
            i, x, a, b = rows[0]
            me.out["value"] = a
            lines = [t(f"**{i}: about {self.f(a)} will be left** at the end of {at}.", f"**{self.item(i)}: करीब {self.f(a)} बचेंगे**, {at} के अंत में।") if a else t(f"**{i}: nothing will be left** at the end of {at}.", f"**{self.item(i)}: शायद कुछ नहीं बचेगा**, {at} के अंत में।"), t(f"{self.f(x)} are in stock now, about {self.f(x - a)} will be given until then.", f"अभी स्टॉक में {self.f(x)} हैं, तब तक करीब {self.f(x - a)} दिए जाएंगे।") + (t(f" If many ask, {'only ' + self.f(b) + ' are' if b else 'nothing is'} left.", f" ज्यादा मांग हो तो {'सिर्फ ' + self.f(b) + ' बचेंगे' if b else 'कुछ नहीं बचेगा'}।") if b < a else ""), new, self.trust([i])]
            self.next(t(f"When will {i} finish?", f"{self.item(i)} का स्टॉक कब खत्म होगा?"), t(f"How many {i} should we buy for the next 3 months?", f"अगले 3 महीने के लिए {self.item(i)} कितना मंगाना है?"))
            return me.say(*lines)
        if not rows:
            return self.nothing()
        gone = [r for r in rows if not r[2]]
        stay = sorted((r for r in rows if r[2]), key=lambda r: -r[2])
        v = sum(self.worth(r[0], r[2]) for r in rows)
        lines = [t(f"**What will be left at the end of {at}:**", f"**{at} के अंत में क्या बचेगा:**")] + [f"- {self.item(r[0])}: " + t(f"about **{self.f(r[2])}** (now {self.f(r[1])})", f"करीब **{self.f(r[2])}** (अभी {self.f(r[1])})") for r in stay[:10]]
        gone and lines.append(t("Nothing left of: ", "कुछ नहीं बचेगा: ") + ", ".join(self.item(r[0]) for r in gone) + ".")
        self.cash and v and lines.append(t(f"Together worth about {self.rs(v)}.", f"कुल मूल्य करीब {self.rs(v)}।"))
        lines += [new, self.trust(self.kept or None)]
        me.table(t("Left at the end of ", "बचेगा: ") + at, [(self.WORD["item"][me.hi], "text"), (t("Now", "अभी"), "qty"), (t("Left", "बचेगा"), "qty"), (t("If many ask", "ज्यादा मांग हो तो"), "qty")], [(self.item(r[0]), *r[1:]) for r in rows])
        self.next(t("What should we buy now?", "अभी क्या क्या मंगाना है?"), t("Which items will finish first?", "कौन सा सामान सबसे पहले खत्म होगा?"))
        return me.say(*lines)

    def do_extra(self):
        me, t = self.me, self.t
        ms = list(range(self.h.now, self.h.now + 12))
        rows = []
        for i, x in self.have.items():
            u, s = self.need(i, ms, self.all) if self.all.alive(i) else (0, 0)
            if x > 0 and x >= s:
                rows.append((i, x, nice(u), x / u if u >= 1 else None))
        rows.sort(key=lambda r: -self.worth(r[0], r[1]) if self.cash else -r[1])
        me.out["value"] = [[r[0], r[1]] for r in rows]
        if not rows:
            return me.say(t("**There is no extra stock.** Every item will be used within a year.", "**कोई फालतू स्टॉक नहीं है।** हर सामान एक साल में लग जाएगा।"))
        lines = [t("**Do not buy these now.** The stock is enough for a whole year or longer:", "**इन्हें अभी न खरीदें।** स्टॉक एक साल या उससे ज्यादा के लिए काफी है:")]
        for i, x, u, y in rows[:10]:
            lines.append(f"- **{self.item(i)}**: " + t(f"{self.f(x)} in stock, ", f"स्टॉक में {self.f(x)}, ") + (t(f"about {self.f(u)} needed in a year", f"साल में करीब {self.f(u)} चाहिए") if y else t("hardly given in the last two years", "पिछले दो साल में लगभग नहीं दिया")))
        v = sum(self.worth(r[0], r[1]) for r in rows)
        self.cash and v and lines.append(t(f"Goods for about {self.rs(v)} lie in the store this way.", f"इस तरह करीब {self.rs(v)} का सामान गोदाम में पड़ा है।"))
        lines.append(t("You could plan a donation with them.", "इनसे किसी दान की योजना बना सकते हैं।"))
        me.table(t("Enough for a year or longer", "एक साल या ज्यादा के लिए काफी"), [(self.WORD["item"][me.hi], "text"), (t("In stock", "स्टॉक में"), "qty"), (t("Needed in a year", "साल में चाहिए"), "qty")], [(self.item(r[0]), r[1], r[2]) for r in rows])
        self.next(t("What should we buy now?", "अभी क्या क्या मंगाना है?"), t("Where can we donate next month?", "अगले महीने कहां दान कर सकते हैं?"))
        me.link("stock")
        return me.say(*lines)

    def do_people(self):
        me, t = self.me, self.t
        rows = sorted(((i, x) for i, x in self.have.items() if x > 0), key=lambda r: -r[1])
        if n := self.p.extra.get("number"):
            ok, few = [r for r in rows if r[1] >= n], [(i, x) for i, x in self.have.items() if x < n and self.h.alive(i)]
            me.out["value"] = [[i, x - n] for i, x in ok + few]
            lines = [t(f"**For {self.f(n)} people, one piece each:**", f"**{self.f(n)} लोगों के लिए, हर एक को एक नग:**")]
            lines.append(t("- Enough in stock: ", "- स्टॉक में काफी है: ") + (", ".join(f"**{self.item(i)}** ({self.f(x)})" for i, x in ok) or t("nothing", "कुछ नहीं")) + ".")
            few and lines.append(t("- Too few: ", "- कम है: ") + ", ".join(t(f"{i} ({self.f(x)}, get {self.f(n - x)})", f"{self.item(i)} ({self.f(x)}, {self.f(n - x)} मंगाएं)") for i, x in sorted(few, key=lambda r: -r[1])) + ".")
            lines.append(t("What they really need, you know best: woolens in winter, note books for schools.", "उन्हें सच में क्या चाहिए, यह आप बेहतर जानते हैं: सर्दी में ऊनी कपड़े, स्कूल के लिए नोटबुक।"))
            self.next(t("Where can we donate next month?", "अगले महीने कहां दान कर सकते हैं?"), t("What should we buy now?", "अभी क्या क्या मंगाना है?"))
            return me.say(*lines)
        if not rows:
            return me.say(t("There is nothing of this in stock.", "इसमें से स्टॉक में कुछ नहीं है।"))
        me.out["value"] = [[i, x] for i, x in rows]
        if len(rows) == 1:
            i, x = rows[0]
            return me.say(t(f"**{self.f(x)} people**, if each gets one {i}.", f"**{self.f(x)} लोग**, अगर हर एक को एक {self.item(i)} मिले।"), t(f"With two for each: {self.f(x // 2)} people.", f"हर एक को दो दें तो {self.f(x // 2)} लोग।"))
        lines = [t("**If each person gets one piece, the stock is enough for:**", "**अगर हर एक को एक नग मिले, तो स्टॉक इतने लोगों के लिए है:**")] + [f"- {self.item(i)}: **{self.f(x)}** " + t("people", "लोग") for i, x in rows[:12]]
        lines.append(t("One person often gets more than one piece. Ask for example \"can we donate 200 ladies suits?\"", "एक व्यक्ति को अक्सर एक से ज्यादा नग मिलते हैं। पूछें, जैसे \"क्या 200 महिला सूट दे सकते हैं?\""))
        self.next(t("Is our stock enough for next month?", "क्या अगले महीने के लिए स्टॉक काफी है?"))
        return me.say(*lines)

    def do_price(self):
        me, t, d = self.me, self.t, self.d
        if not self.cash or not d.has("prices"):
            me.out["denied"] = True
            return me.say(t("You do not have the right to see prices.", "आपको कीमतें देखने का अधिकार नहीं है।"))
        lines = [t("**I cannot know what things will cost later.** That depends on the market and your supplier.", "**आगे कीमत क्या होगी, यह मैं नहीं जान सकता।** यह बाजार और आपके सप्लायर पर है।")]
        for i in (self.p.where.get("item") or [])[:5]:
            r = d.rows("SELECT price, from_date FROM prices WHERE item = ? ORDER BY from_date", [i])[1]
            r and lines.append(f"- {self.item(i)}: " + ", ".join(t(f"Rs. {self.f(a)} from {me.day(b)}", f"{me.day(b)} से रु. {self.f(a)}") for a, b in r[-4:]) + ".")
        lines.append(t("To be careful, add about 5 to 10% to the budget.", "सावधानी के लिए बजट में 5 से 10% जोड़ लें।"))
        self.next(t("Budget for next year", "अगले साल का बजट"))
        return me.say(*lines)

    def do_how(self):
        """The calculation itself, step by step, with the real figures of one item."""
        me, t, h, f = self.me, self.t, self.all, self.f
        about = self.p.extra.get("about") or "all"
        pool = self.kept or self.items
        # The example: the item asked for, or one that is given every year
        firm = [i for i in pool if not self.odd(i) and self.have.get(i)] or pool
        month = self.months[0]
        i = pool[0] if len(pool) == 1 else max(firm, key=lambda i: (min(3, sum(x > 0 for x in h.past(i, month, h.now))), self.worth(i, h.usual(i, month, h.now)), h.usual(i, month, h.now)))
        nm = self.item(i)
        year = lambda k, m: (lambda n0: str((n0 - 12 * k) // 12))(next(x for x in range(m, m - 600, -12) if x < h.now))
        mon = lambda m: self.month(m).rsplit(" ", 1)[0]

        def past(m):
            return ", ".join(t(f"{f(q)} in {year(k, m)}", f"{year(k, m)} में {f(q)}") for k, q in enumerate(h.past(i, m, h.now))) or t("nothing yet", "अभी कुछ नहीं")

        def usual(m):
            """(the calculation written out, its result)"""
            v = h.past(i, m, h.now)
            w = (3, 2, 1)[:len(v)]
            x = h.usual(i, m, h.now)
            return (f"({' + '.join(f'{f(q)} × {k}' for q, k in zip(v, w))}) ÷ {sum(w)} = {f(x)}" if len(v) > 1 else f(x)), x

        gone = h.by.get(i, {}).get(h.now, 0)
        off = lambda m: t(f" {f(gone)} were already given this month, they are taken off.", f" इस महीने {f(gone)} दिए जा चुके हैं, वे घटाए हैं।") if m == h.now and gone else ""
        what = {"levels": t("the minimum and maximum", "न्यूनतम और अधिकतम"), "money": t("the budget", "बजट"), "buy": t("how much to buy", "कितना खरीदना है"), "out": t("when the stock is finished", "स्टॉक कब खत्म होगा"), "all": t("the forecast, the minimum and the maximum", "अनुमान, न्यूनतम और अधिकतम")}.get(about, t("the forecast", "अनुमान"))
        lines = [t(f"**This is how I calculate {what}.** Example: {i}, {self.month(month)}.", f"**{what}: मैं ऐसे निकालता हूं।** उदाहरण: {nm}, {self.month(month)}।"),
                 t(f"**1. I look at the same month of the last 3 years.** {i} given in {mon(month)}: {past(month)}.", f"**1. पिछले 3 साल का वही महीना देखता हूं।** {mon(month)} में {nm} दिया: {past(month)}।")]
        step = 2
        v = h.past(i, month, h.now)
        if about in ("levels", "all"):
            best, side = max(v or [0]), [(max(h.past(i, month + k, h.now) or [0]), month + k) for k in (-1, 1)]
            big, at = max(side)
            lo = h.least(i, month, h.now)
            x, y = self.safe(i, month, h), self.usual(i, month + 1, h)
            a, b = nice(x), max(nice(x), nice(x + y))
            text = t(f"**{step}. Minimum = the highest of these: {f(best)}.**", f"**{step}. न्यूनतम = इनमें सबसे बड़ा: {f(best)}।**")
            text += t(f" The month beside it, {mon(at)}, had up to {f(big)}. Half of that is {f(big / 2)}", f" पास के महीने {mon(at)} में {f(big)} तक दिए गए। उसका आधा {f(big / 2)} है") + (t(", which is more, so I take it, because a donation can move by a month.", ", जो ज्यादा है, इसलिए वही लिया, क्योंकि दान एक महीना आगे-पीछे हो सकता है।") if big / 2 > best else t(", which is not more.", ", जो ज्यादा नहीं है।"))
            lines.append(text + off(month) + t(f" Rounded: **{f(a)}**.", f" गोल करके: **{f(a)}**।"))
            calc, u = usual(month + 1)
            lines.append(t(f"**{step + 1}. Maximum = the minimum + what the next month usually needs**, so that there is time to order. {mon(month + 1)} was {past(month + 1)}. The newest year counts 3 times, the one before 2 times: {calc}.", f"**{step + 1}. अधिकतम = न्यूनतम + अगले महीने की आम जरूरत**, ताकि मंगाने का समय मिले। {mon(month + 1)} में: {past(month + 1)}। सबसे नया साल 3 बार गिना, उससे पहले का 2 बार: {calc}।") + t(f" So {f(x)} + {f(y)}, rounded: **{f(b)}**.", f" इसलिए {f(x)} + {f(y)}, गोल करके: **{f(b)}**।"))
            me.out["value"] = [a, b]
            lines.append(t(f"**Result:** keep at least **{f(a)}** and at most **{f(b)}** {i} in {self.month(month)}.", f"**नतीजा:** {self.month(month)} में {nm} कम से कम **{f(a)}** और ज्यादा से ज्यादा **{f(b)}** रखें।"))
        else:
            calc, u = usual(month)
            lines.append(t(f"**2. The newest year counts most:** 3 times, the one before 2 times, the oldest once. {calc}. So about **{f(nice(u))}** are usually needed.", f"**2. सबसे नया साल सबसे ज्यादा गिना जाता है:** 3 बार, उससे पहले का 2 बार, सबसे पुराना 1 बार। {calc}। इसलिए आम तौर पर करीब **{f(nice(u))}** चाहिए।") + off(month))
            me.out["value"] = nice(u)
            if about == "expect":
                lines.append(t(f"**3. \"If many ask\"** is the highest of these years, or half of a stronger month beside it: **{f(nice(self.safe(i, month, h)))}**.", f"**3. \"ज्यादा मांग हो तो\"** = इन सालों में सबसे बड़ा, या पास के बड़े महीने का आधा: **{f(nice(self.safe(i, month, h)))}**।"))
            elif about == "out" and i in self.have:
                x, parts, m = self.have[i], [], h.now
                while m < h.now + 24 and len(parts) < 12 and x > 0:
                    n = round(self.usual(i, m, h))
                    if n >= .5:
                        x -= n
                        parts.append(f"{mon(m)} −{f(n)} = {f(max(0, x))}")
                    m += 1
                e = self.ends(i)
                lines.append(t(f"**3. I take this off the stock, month by month.** {f(self.have[i])} in stock: {', '.join(parts) or 'already finished'}.", f"**3. इसे हर महीने स्टॉक में से घटाता हूं।** स्टॉक {f(self.have[i])}: {', '.join(parts) or 'पहले से खत्म'}।"))
                lines.append(t(f"**Result:** finished in **{self.month(e)}**.", f"**नतीजा:** **{self.month(e)}** में खत्म।") if e else t("**Result:** it lasts more than two years.", "**नतीजा:** दो साल से ज्यादा चलेगा।"))
            elif i in self.have:
                if not self.given or len(self.months) < 2:
                    self.set(list(range(self.months[0], self.months[0] + 3)))
                n, s = self.need(i, h=h)
                lines.append(t(f"**3. I add up the months** {self.label()}: {' + '.join(f(self.usual(i, m, h)) for m in self.months)} = {f(n)}. For safety I count one month as a heavy one: {f(s)}.", f"**3. महीने जोड़ता हूं**, {self.label()}: {' + '.join(f(self.usual(i, m, h)) for m in self.months)} = {f(n)}। सुरक्षा के लिए एक महीना ज्यादा मांग वाला गिनता हूं: {f(s)}।"))
                st, q = self.start(i), self.buy(i)
                then = t(" left in stock by then", " तब तक स्टॉक में बचे") if self.months[0] > h.now else t(" in stock", " स्टॉक में")
                lines.append(t(f"**4. I take off the stock:** {f(s)} − {f(st)}{then} = {f(max(0, s - st))}. Rounded: buy **{f(q)}**." if q else f"**4. I take off the stock:** {f(st)}{then} is enough, so nothing has to be bought.", f"**4. स्टॉक घटाता हूं:** {f(s)} − {f(st)}{then} = {f(max(0, s - st))}। गोल करके: **{f(q)}** खरीदें।" if q else f"**4. स्टॉक घटाता हूं:** {f(st)}{then} काफी हैं, इसलिए कुछ नहीं खरीदना।"))
                me.out["value"] = q
                if about == "money" and self.cash and self.price.get(i):
                    lines.append(t(f"**5. Times the price of today:** {f(q)} × Rs. {f(self.price[i])} = {self.rs(self.worth(i, q))}. All items are added up this way.", f"**5. आज की कीमत से गुणा:** {f(q)} × रु. {f(self.price[i])} = {self.rs(self.worth(i, q))}। सभी सामान इसी तरह जुड़ते हैं।"))
        lines.append(t("It is the same for every item and month.", "हर सामान और हर महीने के लिए यही तरीका है।"))
        lines.append(t("I only know what was entered. Add a new camp or a big request yourself.", "मुझे सिर्फ वही पता है जो दर्ज है। नया शिविर या बड़ी मांग खुद जोड़ लें।"))
        self.next(t(f"Minimum and maximum stock of {i} for each month", f"{nm} का हर महीने का न्यूनतम और अधिकतम स्टॉक") if about in ("levels", "all") else t("How do you calculate minimum and maximum?", "न्यूनतम और अधिकतम कैसे निकालते हैं?"), t("How is the budget calculated?", "बजट कैसे निकालते हैं?") if about != "money" else "", t("How reliable is the forecast?", "अनुमान कितना सही है?"))
        return me.say(*lines)

    def do_sure(self):
        me, t = self.me, self.t
        r = {i: self.all.tried(i) for i in self.items}
        n, ok, q, got = (sum(x[k] for x in r.values()) for k in range(4))
        if n < 3:
            return me.say(t("**Not very sure.** There are too few old entries to test it.", "**बहुत पक्का नहीं।** जांचने के लिए पुरानी एंट्री बहुत कम हैं।"))
        me.out["value"] = [ok, n]
        good = sorted((i for i, x in r.items() if x[0] >= 4 and x[1] >= .7 * x[0]), key=lambda i: -r[i][1] / r[i][0])
        bad = [i for i in self.items if self.odd(i)]
        lines = [t("**It is a good help, but not a promise.**", "**यह अच्छी मदद है, पर वादा नहीं।**"), t(f"I tested it on the last two years, as if I did not know them. The higher figure was enough in **{ok} of {n}** cases, about {round(10 * ok / n)} times out of 10.", f"मैंने इसे पिछले दो साल पर जांचा, जैसे मुझे वे पता न हों। बड़ी संख्या **{n} में से {ok}** बार काफी रही, यानी 10 में से करीब {round(10 * ok / n)} बार।")]
        good and lines.append(t("Works well for: ", "इनमें अच्छा चलता है: ") + ", ".join(map(self.item, good[:8])) + ".")
        bad and lines.append(t("Hard to guess, because they are given irregularly: ", "इनका अंदाजा मुश्किल है, क्योंकि ये नियमित नहीं दिए जाते: ") + ", ".join(map(self.item, bad[:8])) + ".")
        lines.append(t("How it works: I look at the same month in the last three years, and the newest year counts most. I do not know of a new camp or a big request, so tell your team and add that yourself.", "यह कैसे चलता है: मैं पिछले तीन साल का वही महीना देखता हूं, और सबसे नया साल सबसे ज्यादा गिनता है। नए शिविर या बड़ी मांग का मुझे पता नहीं होता, वह आप खुद जोड़ लें।"))
        me.table(t("Tested on the last two years", "पिछले दो साल पर जांच"), [(self.WORD["item"][me.hi], "text"), (t("Months with goods given", "जिन महीनों में दिया"), "qty"), (t("Higher figure was enough", "बड़ी संख्या काफी रही"), "qty")], [(self.item(i), x[0], x[1]) for i, x in r.items() if x[0]])
        self.next(t("Forecast for the next 3 months", "अगले 3 महीने का अनुमान"), t("What should we buy now?", "अभी क्या क्या मंगाना है?"))
        return me.say(*lines)


def run(me, p) -> dict:
    return Ahead(me, p).run()
