"""Answers one question. Laravel starts it, writes one JSON object to stdin and reads lines of JSON from stdout:
{"step": "read"} while it works, then {"answer": {...}}, or {"error": "..."}.

By hand: python main.py --check
"""
import json
import os
import re
import sys
import threading
import warnings

warnings.filterwarnings("ignore")
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))


def send(x: dict):
    sys.stdout.buffer.write(json.dumps(x, ensure_ascii=False, default=str).encode("utf-8", "replace") + b"\n")
    sys.stdout.buffer.flush()


def step(name: str):
    send({"step": name})


def unsure(p) -> bool:
    """Is this a question for the language model?"""
    if p.kind == "topic" and p.extra["topic"] in ("outside", "chat"):
        return True
    if p.kind in ("talk", "topic", "me", "suggest", "check", "plan", "hello", "thanks", "bot", "guide", "write", "entry"):
        return False
    return p.kind == "unknown" or p.sure < .55 or any(len(w) > 2 for w in p.unknown)


def answer(ask: dict) -> dict:
    from sevarth.answer import Answer
    from sevarth.data import Data
    from sevarth.think import Mind

    q = ask["question"].strip()
    # "2" or "the first one" after questions were offered
    if (m := re.fullmatch(r"(?:no\.? ?|number |option |the )?(?:([1-4])|(first|pehla|pehli|पहला|पहली)|(second|dusra|dusri|दूसरा|दूसरी)|(third|teesra|teesri|तीसरा|तीसरी))(?: one| wala| wali)?\W*", q.lower())) and ask.get("offers"):
        n = int(m[1]) if m[1] else 1 if m[2] else 2 if m[3] else 3
        q = ask["offers"][n - 1] if n <= len(ask["offers"]) else q
    step("read")
    data = Data(ask["tables"], ask["today"])
    mind = Mind(data)
    plan = mind.read(q, ask.get("state"))
    lang = ask.get("lang") or "en"
    step("count")
    out = Answer(data, mind, lang, bool(ask.get("model"))).run(plan)
    out["by"] = "python"
    if ask.get("model") and unsure(plan):
        from sevarth import model
        try:
            latin = not re.search(r"[\u0900-\u097f]", q)
            better = model.answer(q, data, mind, model.Model(ask["model"]), "latin" if lang == "hi" and latin else lang, ask.get("before") or [], step)
            if better and better["text"]:
                better["by"] = "model"
                return better
        except Exception as e:
            out["model_error"] = f"{type(e).__name__}: {e}"[:300]
    # What the next short question ("and last year?") goes on from
    if out["kind"] not in ("talk", "me", "suggest", "unknown", "guide", "hello", "thanks", "bot", "write"):
        out["state"] = plan.state()
    elif ask.get("state") and out["kind"] != "unknown":
        out["state"] = ask["state"]
    return out


def check() -> dict:
    import numpy
    import rapidfuzz
    import sklearn

    from sevarth.intent import Classifier
    sure = Classifier().guess(" how many NAME_item sent ")[1]
    return {"ok": True, "python": sys.version.split()[0], "sklearn": sklearn.__version__, "rapidfuzz": rapidfuzz.__version__, "numpy": numpy.__version__, "sure": round(float(sure), 2)}


def main():
    if "--check" in sys.argv:
        send(check())
        return
    ask = json.loads(sys.stdin.buffer.read().decode("utf-8"))
    # Whatever happens, the program does not stay behind when the page is long gone
    t = threading.Timer(float(ask.get("seconds") or 60), lambda: (send({"error": "too slow"}), os._exit(3)))
    t.daemon = True
    t.start()
    try:
        send({"answer": answer(ask)})
    except Exception as e:
        import traceback
        traceback.print_exc()
        send({"error": f"{type(e).__name__}: {e}"[:300]})


if __name__ == "__main__":
    main()
