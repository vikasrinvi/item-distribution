"""Hindi, Hindi in English letters, and English in one set of plain English words.

Only phrases are listed here. Names of goods and places are not; those come from the register itself (names.py).
"""
import functools
import re
import unicodedata

try:
    from rapidfuzz import fuzz

    def alike(a: str, b: str) -> float:
        return fuzz.ratio(a, b)
except ImportError:
    from difflib import SequenceMatcher

    def alike(a: str, b: str) -> float:
        return 100 * SequenceMatcher(None, a, b).ratio()

DIGITS = str.maketrans("०१२३४५६७८९", "0123456789")
NUKTA = {"क़": "क", "ख़": "ख", "ग़": "ग", "ज़": "ज", "ड़": "ड", "ढ़": "ढ", "फ़": "फ", "य़": "य"}


@functools.lru_cache(maxsize=20000)
def fold(s: str) -> str:
    """One spelling for letters that look the same: ड़ and ड, चाँद and चांद."""
    s = unicodedata.normalize("NFC", s.lower().translate(DIGITS))
    for a, b in NUKTA.items():
        s = s.replace(a, b)
    return s.replace("\u093c", "").replace("ँ", "ं").replace("\u200d", "").replace("\u200c", "")


def tokens(s: str) -> list:
    s = fold(s)
    s = re.sub(r"(\d),(?=\d)", r"\1", s)
    s = re.sub(r"['’`]s\b", "", s)
    return re.findall(r"\bq[1-4]\b|\d{1,2}(?:st|nd|rd|th)\b|\d{1,4}[-/.]\d{1,2}[-/.]\d{2,4}|[a-z]{1,4}\d{3,4}\s?-\s?\d+|\d{2,4}\s?-\s?\d{2,4}(?!\d)|\d+(?:\.\d+)?%?|[^\W\d_]+(?:[\u0900-\u097f]*[^\W\d_]*)*(?:-[^\W\d_]+)*|%", s)


# canonical: the ways it is said. A canonical "" means: says nothing.
SAID = {
    "began": "first time|for the first time|pehli baar|pahli baar|पहली बार|since when|from when|kab se|कब से|when did we start|when did we begin",
    "opening": "opening stock|opening balance|opening quantity|opening|shuruati stock|शुरुआती स्टॉक|शुरुआती|प्रारंभिक स्टॉक",
    "how many": "how much|how many|howmany|howmuch|number of|no of|count of|count|quantity of|quantity|qty|kitna|kitni|kitne|kitnaa|kitney|kitnी|kittne|kitana|कितना|कितनी|कितने|कितनि|कुल कितने|sankhya|संख्या|मात्रा",
    "sent": "sent|di|di hai|send|sending|sends|given|give|gave|giving|gives|gived|distributed|distribute|distributing|distribution|distributions|donated|donate|donating|donation|donations|donates|dispatched|dispatches|issued|issue|issuing|supplied|supply|delivered|handed out|cover|covered|covering|reach|reached|help|helped|helping|serve|served|benefit|benefited|benefitted|gave out|give out|given out|went|goes|go|shipped|"
            "bheja|bheji|bheje|bhejna|bheja gaya|bheji gayi|bheje gaye|bhejaa|bhejee|diya|diye|di gayi|diya gaya|diye gaye|de diya|dia|baanta|banta|bante|baante|baanti|baanta gaya|bata gaya|vitran|vitarit|daan|dan|daan kiya|gaya|gayi|gaye|"
            "भेजा|भेजी|भेजे|भेजना|भेज|दिया|दिए|दिये|दी|दी गई|दिया गया|दिए गए|बांटा|बांटी|बांटे|बांट|वितरण|वितरित|दान|दान किया|दान दिया|गया|गई|गए|गयी|गये|भेजा गया|भेजी गई|भेजे गए",
    "received": "received|receive|receiving|recieved|recieve|bought|buy|buying|purchased|purchase|purchases|purchasing|procured|came in|came|come|arrived|arrive|inward|incoming|took in|"
                "aaya|aayi|aaye|aya|ayi|aye|aata|kharida|kharidi|kharide|khareeda|khareedi|mangaya|mangaye|prapt|liya|"
                "आया|आई|आए|आयी|आये|खरीदा|खरीदी|खरीदे|मंगाया|मंगाए|मंगवाया|प्राप्त|लिया|खरीद",
    "got": "took|taken|got|get|getting|gets|obtained|mila|mili|mile|milaa|मिला|मिली|मिले|मिलता",
    "returned": "returned|return|returns|came back|sent back|wapas|wapis|vapas|lautaya|वापस|लौटाया|लौटा|वापिस",
    "stock": "can we still give|can we give|store me|store mein|rakha hai|rakhe hai|rakhe hain|rakhi hai|pada hai|pade hai|pade hain|padi hai|स्टोर में|stock|stocks|stok|stoke|in stock|in store|in the store|in godown|godown|inventory|balance|on hand|bacha|bachi|bache|bacha hua|bacha hai|bachaa|baki|baaki|maujud|maujood|uplabdh|remaining|remain|remains|left|left over|leftover|available|availability|in hand|"
             "स्टॉक|स्टाक|बचा|बची|बचे|बाकी|शेष|मौजूद|उपलब्ध|गोदाम|भंडार|बचा हुआ",
    "empty": "khatam ho gaye|khatm ho gaya|khatm ho gaye|khatam ho chuka|khatam ho chuke|खत्म हो गए|खत्म हो गये|खत्म हो चुके|empty|out of stock|zero stock|finished|over|nil|khatam ho gaya|khatam ho gayi|khaali|khali|खाली|खत्म हो गया|खत्म हो गई|खत्म हो चुका",
    "low": "saman kam hai|kam hai|सामान कम है|कम है|low|running low|below minimum|below the minimum|short|shortage|less stock|kam bacha|kam stock|kami|कमी|कम बचा|कम स्टॉक",
    "runout": "kam padne wala|kam padne wale|kam padne wali|kam padega|kam padegi|kam pad|कम पड़ने वाला|कम पड़ने वाले|कम पड़ेगा|run out|runs out|running out|finish|will last|last long|how long will|how long does|lasts|last until|lasting|enough|sufficient|khatam|khatam hoga|khatam hogi|khatm|kab tak chalega|kab tak|chalega|chalegi|खत्म|खत्म होगा|खत्म होगी|कब तक|कब तक चलेगा|चलेगा|चलेगी|काफी",
    "need": "need|needed|needs|require|required|requirement|should we buy|should we order|should i buy|should i order|to buy|to order|to purchase|what to buy|reorder|must buy|must order|procure|chahiye|chahiye hoga|zarurat|jarurat|kharidna|kharidna chahiye|mangana|mangwana|order karna|order|चाहिए|जरूरत|आवश्यकता|खरीदना|मंगाना|मंगवाना|ऑर्डर",
    "forecast": "coming|आगामी|forecast|forecasts|predict|prediction|predicted|projection|projected|estimate|estimated|expected|expect|future|coming months|next months|next month|next year|next few months|upcoming|anuman|andaza|agle mahine|agle saal|aage|अनुमान|अंदाजा|अगले महीने|अगले साल|आगे|भविष्य|आने वाले",
    "value": "value|values|worth|rupees|rupee|rs|inr|₹|amount|money|cost|costs|costing|price total|spent|spend|spending|expense|expenses|expenditure|rupaye|rupay|rupaya|rupye|rupiya|paisa|paise|paise ka|keemat ka|mulya|moolya|kharch|kharcha|lagat|रुपये|रुपए|रुपया|रुपयों|पैसा|पैसे|मूल्य|राशि|लागत|खर्च|खर्चा|कीमत का",
    "price": "price|prices|rate|rates|mrp|unit price|per piece price|daam|dam|keemat|kimat|bhav|bhaav|दाम|कीमत|भाव|रेट|मूल्य प्रति",
    "gate passes": "gate passes|gatepasses|gate-passes|how many times|how often|kitni baar|kitne baar|baar|times|dispatch count|कितनी बार|बार|गेट पासों",
    "gate pass": "gate pass|gatepass|gate-pass|pass number|gate pass number|pass no|gate pass no|गेट पास|गेटपास|गेट पास नंबर",
    "entries": "happened|happening|happen|activity|activities|kya hua|kya kya hua|क्या हुआ|entries|entry|records|record|transactions|transaction|register entries|entri|entriyan|entriya|एंट्री|एंट्रियां|एंट्रियों|रिकॉर्ड",
    "place": "kis kis ko|kis kis|kinko|kinhe|किस किस को|किन को|किनको|place|places|destination|destinations|town|towns|city|cities|village|villages|location|locations|area|areas|where|whom|to whom|which place|jagah|jagahon|jagha|kahan|kaha|kahaan|kahan kahan|kidhar|gaon|gaanv|shahar|kisko|kisko kisko|kise|"
             "जगह|जगहें|जगहों|कहां|कहां कहां|किधर|गांव|शहर|स्थान|किसको|किसे|किन जगहों",
    "item": "item|items|goods|product|products|article|articles|material|materials|things|thing|stuff|saman|samaan|saamaan|saman|maal|mal|cheez|cheej|cheezen|cheejen|vastu|सामान|माल|चीज|चीजें|चीजों|वस्तु|वस्तुएं|सामानों",
    "category": "category|categories|kind of goods|type of goods|types of goods|shreni|shreniyan|श्रेणी|श्रेणियां|श्रेणियों|प्रकार",
    "department": "department|departments|dept|vibhag|vibhaag|विभाग|विभागों",
    "supplier": "who supplied|who supplies|supplied by|bought from whom|bought from|purchased from|purchased from whom|received from whom|came from whom|kisne supply kiya|किसने सप्लाई किया|supplier|suppliers|vendor|vendors|party|parties|seller|company|companies|from whom|kis se|kisse|kahan se|kis party|पार्टी|पार्टियां|सप्लायर|विक्रेता|किससे|किस से|कहां से|कंपनी",
    "person": "person|persons|people|who|by whom|requested by|recipient|recipients|receiver|receivers|beneficiary|beneficiaries|kisne|kaun|kaun kaun|kis vyakti|vyakti|log|logon|किसने|कौन|व्यक्ति|लोग|लोगों|किन लोगों",
    "vehicle": "vehicle|vehicles|truck|trucks|gaadi|gadi|gadiyan|vahan|गाडी|गाडियां|वाहन|ट्रक",
    "driver": "driver|drivers|chalak|ड्राइवर|चालक",
    "user": "who entered|entered by|entered|staff|user|users|operator|employee|kisne entry ki|किसने एंट्री की|किसने भरा|किसने दर्ज किया|दर्ज किया|कर्मचारी",
    "district": "district|districts|zila|jila|zile|jile|जिला|जिले|जिलों",
    "month": "month|months|monthly|month wise|monthwise|month-wise|by month|per month|every month|each month|month by month|mahina|mahine|mahino|maheena|maheene|mahine ka|mahine mein|har mahine|mahinewar|maah|mah|महीना|महीने|महीनों|हर महीने|महीनेवार|माह|मासिक|माहवार",
    "year": "year|years|yearly|year wise|yearwise|year-wise|by year|per year|every year|each year|annual|annually|financial year|financial years|saal|sal|saalon|har saal|varsh|saalana|salana|साल|सालों|हर साल|वर्ष|सालाना|वार्षिक|वित्तीय वर्ष|सालवार",
    "day": "day|days|daily|date|dates|day wise|per day|each day|din|dino|roz|rozana|tarikh|tareekh|दिन|दिनों|रोज|रोजाना|तारीख|दैनिक",
    "quarter": "quarter|quarters|quarterly|timahi|तिमाही",
    "week": "week|weeks|weekly|hafta|hafte|हफ्ता|हफ्ते|सप्ताह",
    "which": "kaun kaun si|kaun kaun se|kaun kaun sa|kon kon si|kon kon se|कौन कौन सी|कौन कौन से|कौन कौन सा|कौन-कौन सी|कौन-कौन से|which|which all|what all|kaun sa|kaun si|kaun se|kaunsa|kaunsi|kaunse|konsa|konsi|konse|kis|kin|kin kin|कौन सा|कौन सी|कौन से|कौनसा|कौनसी|कौनसे|किस|किन|किन किन|कौन कौन से",
    "what": "what|whats|what is|what are|kya|kya kya|kyaa|क्या|क्या क्या",
    "when": "when|on which date|on what date|which date|what date|kab|kab kab|kis din|kis tarikh|कब|कब कब|किस दिन|किस तारीख|किस तारीख को",
    "why": "why|reason|reasons|what caused|kyun|kyon|kyu|kyo|wajah|karan|क्यों|क्यूं|कारण|वजह",
    "most": "टॉप|busiest|most active|active|most popular|popular|favourite|favorite|most|largest|highest|biggest|maximum|max|top|greatest|main|major|leading|best|more than others|sabse zyada|sabse jyada|sabse jada|sabse jyda|sabse adhik|sabse bada|sabse badi|sabse bade|sabse uncha|zyadatar|jyadatar|सबसे ज्यादा|सबसे अधिक|सबसे बडा|सबसे बडी|सबसे बडे|अधिकतम|ज्यादातर|मुख्य",
    "least": "worst|weakest|poorest|slowest|least|lowest|smallest|minimum|min|fewest|bottom|sabse kam|sabse chhota|sabse choti|sabse chota|सबसे कम|सबसे छोटा|सबसे छोटी|न्यूनतम",
    "single": "single|one time|at once|in one go|ek baar mein|ek hi baar|ek baar me|एक बार में|एक ही बार|एकल",
    "more than": "more than|greater than|above|over than|at least|atleast|exceeding|exceeds|exceeded|over|se zyada|se jyada|se adhik|se upar|से ज्यादा|से अधिक|से ऊपर",
    "less than": "less than|below|under|fewer than|lower than|at most|se kam|se neeche|से कम|से नीचे",
    "never": "left out|leave out|missed out|chhoot gaya|chhoot gayi|chhut gaya|chhut gaye|not served|not reached|not covered|not helped|did not send|did not give|not yet given|never|nothing|not get|not got|not receive|not received|not sent|not given|did not get|didnt get|did not receive|didnt receive|dont get|have not received|havent received|has not received|not distributed|not donated|without any|got no|received no|no goods|zero goods|kuch nahi|kuchh nahi|nahi mila|nahi mili|nahi mile|nahi bheja|nahi bheji|nahi bheje|nahi diya|nahi di|nahi gaya|nahin|nahi|kabhi nahi|"
             "कुछ नहीं|नहीं मिला|नहीं मिली|नहीं भेजा|नहीं भेजी|नहीं भेजे|नहीं दिया|नहीं गया|कभी नहीं|नहीं",
    "compare": "compare|compared|comparison|comparing|versus|vs|difference|difference between|diff|differ|against|muqabla|mukabla|tulna|tulna karo|antar|fark|farak|farq|मुकाबला|तुलना|अंतर|फर्क|तुलना में|मुकाबले",
    "change": "go down|went down|gone down|going down|go up|went up|gone up|going up|ghata|ghati|ghat gaya|badh gaya|badhi|घटा|घटी|better|worse|improve|improved|improving|progress|doing better|behtar|बेहतर|increase|increased|increasing|decrease|decreased|decreasing|growth|grew|grow|grown|rise|risen|rose|fall|fell|fallen|falling|drop|dropped|decline|declined|change|changed|went up|went down|up or down|more or less|badha|badhi|badhe|ghata|ghati|ghate|badhat|kam hua|zyada hua|बढा|बढी|बढे|घटा|घटी|घटे|बढत|बढोतरी|गिरावट|बदलाव|कम हुआ|ज्यादा हुआ",
    "trend": "trend|trends|pattern|over time|over the years|over the months|history|graph|chart|season|seasonal|ruझan|rujhan|रुझान|इतिहास|ग्राफ|चार्ट|मौसम",
    "percent": "percent|percentage|%|share|proportion|ratio|part of|portion|fraction|pratishat|hissa|kitna hissa|प्रतिशत|फीसदी|हिस्सा|अनुपात",
    "average": "average|averages|avg|mean|on average|typical|typically|usual|usually|normally|ausat|austan|औसत|औसतन|आमतौर",
    "first": "first|earliest|oldest|starting|began|begin|started|start|pehla|pehli|pehle|pahla|pahli|pahle|sabse pehle|sabse pehla|पहला|पहली|पहले|सबसे पहले|सबसे पहला|शुरू|शुरुआत",
    "last": "last|latest|recent|recently|newest|most recent|last time|previous|aakhri|akhri|aakhiri|akhiri|haal|haal hi|naya|taaza|pichla|pichli|pichle|आखिरी|अंतिम|हाल|हाल ही|हालिया|ताजा|पिछला|पिछली|पिछले|नवीनतम",
    "summary": "खास बातें|खास बात|मुख्य बातें|khaas baatein|khas baatein|khas baten|how are donations going|how is donation going|how is the donation going|how is our donation going|summary|summarise|summarize|summery|overview|overall|highlights|key points|insight|insights|findings|analysis|analyse|analyze|analytics|how are we doing|how is it going|performance|status report|report|reports|big picture|saransh|saraansh|jankari do|kaisa chal raha|kaisa raha|haal kaisa|सारांश|विश्लेषण|कैसा चल रहा|कैसा रहा|निष्कर्ष|रिपोर्ट|प्रदर्शन",
    "about": "about|tell me about|details of|detail of|details|detail|information|info|information on|profile|profile of|describe|everything about|all about|ke baare mein|ke bare me|ke bare mein|ke baare me|baare mein|bare me|jankari|jaankari|vivaran|के बारे में|जानकारी|विवरण|ब्योरा",
    "unusual": "अलग लगती है|अलग लगती|अलग लगता|data quality|quality issues|data issues|data problems|issues|problems|unusual|abnormal|strange|odd|outlier|outliers|anomaly|anomalies|suspicious|mistake|mistakes|wrong entries|wrong entry|error|errors|doubtful|galat|galti|gadbad|ajeeb|असामान्य|गलत एंट्री|गलती|गलत|गडबड|संदिग्ध|अजीब",
    "together": "together|along with|usually with|combination|combinations|go with|pair|pairs|saath saath|saath mein|sath sath|एक साथ|साथ साथ|साथ में",
    "pending": "still to be delivered|to be delivered|not yet delivered|yet to reach|nahi pahuncha|nahi pahunche|नहीं पहुंचा|नहीं पहुंचे|pending|waiting|not dispatched|undelivered|not delivered|yet to deliver|yet to be delivered|yet to be dispatched|on the way|in transit|still in the store|awaiting|baaki dispatch|raaste mein|raste me|लंबित|रास्ते में|रुका|रुके",
    "draft": "without finishing|not completed|incomplete entries|draft|drafts|unfinished|incomplete|not finished|not saved|adhura|adhuri|ड्राफ्ट|अधूरा|अधूरी|अधूरे",
    "direct": "direct|directly|without stock|without stocking|seedha|sidha|seedhe|sidhe|सीधे|सीधा|सीधी",
    "how to": "where should i|where do i enter|where to enter|how to|how do i|how do we|how can i|how can we|how should i|how do you|how can one|how does one|steps to|steps for|way to|process to|process of|procedure|guide me|teach me|help me|where do i|where can i|where to|kaise|kaise kare|kaise karen|kaise karu|kaise karte|kaise karna|kaise hoga|tarika|tareeka|कैसे|कैसे करें|कैसे करूं|कैसे करते|तरीका|विधि",
    "list": "list|lists|show|show me|give me|display|names|names of|name|dikhao|dikha|dikhaiye|dikhana|batao|bataiye|bata|naam|suchi|soochi|दिखाओ|दिखाएं|दिखाइए|बताओ|बताएं|बताइए|नाम|सूची|लिस्ट",
    "all": "all|total|totals|in total|altogether|sum|entire|whole|complete|kul|kul mila kar|saara|sara|sare|saare|sab|sabhi|poora|pura|कुल|सारा|सारे|सब|सभी|पूरा|पूरे|टोटल",
    "today": "today|aaj|aaj tak|आज", "yesterday": "yesterday|kal|कल", "now": "now|currently|current|at present|right now|presently|abhi|filhal|is samay|अभी|फिलहाल|इस समय|वर्तमान",
    "this": "this|is|current|chalu|iss|इस|चालू", "past": "past", "since": "since|from|after|onwards|se|ke baad|ke baad se|के बाद|से", "until": "until|till|upto|up to|before|to|tak|se pehle|तक|से पहले",
    "between": "between|beech|ke beech|के बीच|बीच", "and": "and|aur|or|&|plus|evam|tatha|ya|और|या|तथा|एवं", "also": "also|only|same for|what about|how about|and what about|aur kya|bhi|sirf|bas|भी|सिर्फ|केवल|बस",
    "each": "by|per|each|every|wise|according to|grouped by|group by|breakdown|break up|split|har|prati|ke hisab se|ke hisaab se|ke anusar|हर|प्रति|के अनुसार|के हिसाब से|अनुसार|वार",
    "enter": "enter|make an entry|fill|fill in|type in|record a|save|add|create|insert|bharna|bharu|bharen|bhare|darj|daalna|dalna|jodna|jodu|jode|banaye|banana|भरना|भरूं|भरें|दर्ज|डालना|डालें|जोडना|जोडें|जोडो|बनाएं|बनाना", "delete": "delete|remove|erase|cancel|undo|hatao|hatana|hataye|radd|mitao|हटाओ|हटाना|हटाएं|रद्द|मिटाओ",
    "edit": "edit|modify|correct|correction|fix|update|badlo|badalna|badle|theek|thik|sudhar|sudharna|sahi karna|बदलो|बदलना|बदलें|ठीक|सुधार|सुधारना|सही करना", "print": "print|printing|download|export|chhapna|print karna|छापना|प्रिंट|डाउनलोड|एक्सपोर्ट|निकालना",
    "": "yet|तुम|आप|यहां|पासवर्ड|बैकअप|कुछ|जानना|चाहता|चाहती|janna|chahta|chahti|जाएगा|जाएगी|जाएंगे|suppose|plan|planning|dena|denge|urgently|urgent|lagta|lagti|lagte|lagenge|lagti hai|अलग अलग|अलग-अलग|alag alag|कोई|koi|दो|दीजिए|soon|jaldi|जल्दी|keep|kept|aaj tak|आज तक|mange|maange|manga|मांगे|मांगा|मांगी|till date|to date|upto date|up to date|so far|as of now|during|si|jinko|jisko|jinhe|unki|unka|unko|iski|uski|goes|went to|still|end|ending|beginning|out|both|dono|donon|दोनों|but|hona|hone|hoga|jata|jati|jaata|jaati|jate|होना|होने|होगा|जाता|जाती|जाते|requested|requests|asked for|should|must|anything|something|everything|type|types|kind|kinds|different|various|make|made|makes|carried|carry|carries|new|naya|nayi|नया|नई|नए|then|more|okay|data|database|register|number|यहां|yahan|here|every one|full|fully|really|till now|until now|abhi tak|ab tak|अब तक|अभी तक|the|a|an|of|in|on|at|for|did|do|does|done|doing|was|were|are|be|been|being|is there|are there|there|has|have|had|having|we|our|us|i|my|me|you|your|they|them|their|it|its|that|these|those|please|pls|plz|kindly|can|could|would|will|shall|may|might|so|far|just|exactly|actually|any|some|as|with|by the|then|than|also know|want|know|let|tell|say|find|see|look|check|calculate|get me|pieces|piece|pcs|units|unit|nos|numbers|"
        "ka|ki|ke|ko|mein|me|main|hai|hain|he|tha|thi|the|ho|hua|hui|hue|raha|rahi|rahe|ne|par|pe|wala|wali|wale|humne|hum|hamne|hamara|hamare|hamari|apna|apne|mujhe|muje|kar|karo|kare|karna|kiya|kiye|liye|to bhi|ji|na|zara|jara|ek|nag|pees|"
        "का|की|के|को|में|मे|है|हैं|था|थी|थे|हो|हुआ|हुई|हुए|रहा|रही|रहे|ने|पर|वाला|वाली|वाले|हमने|हम|हमारा|हमारे|हमारी|अपना|अपने|मुझे|कर|करो|करें|करना|किया|किए|लिए|जी|ना|जरा|नग|पीस|तो|यह|ये|वह|वे|कृपया",
}

PHRASES = {}
for canon, ways in SAID.items():
    for w in ways.split("|"):
        PHRASES.setdefault(tuple(fold(w).split()), canon)
LONGEST = max(len(p) for p in PHRASES)
VOCAB = {p[0] for p in PHRASES if len(p) == 1 and len(p[0]) >= 5 and p[0].isascii()}
CANON = {c for c in SAID if c}


def canon(toks: list):
    """(tokens in canonical words, unknown words, both in their order). A dict (a name, a period) stays as it is."""
    out, unknown, full, i = [], [], [], 0
    while i < len(toks):
        if isinstance(toks[i], dict):
            out.append(toks[i])
            full.append(toks[i])
            i += 1
            continue
        for n in range(min(LONGEST, len(toks) - i), 0, -1):
            part = toks[i:i + n]
            if all(isinstance(t, str) for t in part) and tuple(part) in PHRASES:
                c = PHRASES[tuple(part)]
                c and (out.append(c), full.append(c))
                i += n
                break
        else:
            t = toks[i]
            near = max(VOCAB, key=lambda v: alike(t, v)) if len(t) >= 5 and t.isascii() and t.isalpha() else None
            if near and alike(t, near) >= 84 and t[0] == near[0]:
                c = PHRASES[(near,)]
                c and (out.append(c), full.append(c))
            elif not re.fullmatch(r"[\d.%\-/]+", t):
                unknown.append(t)
                full.append(t)
            else:
                out.append(t)
                full.append(t)
            i += 1
    return out, unknown, full
