"""python -m unittest discover -s ai/tests   (from the main folder, with the Python of ai/venv)"""
import json
import os
import re
import sqlite3
import subprocess
import sys
import threading
import unittest
from http.server import BaseHTTPRequestHandler, HTTPServer

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path[:0] = [os.path.dirname(HERE), HERE]
from register import TODAY, tables  # noqa: E402
from sevarth.answer import Answer  # noqa: E402
from sevarth import plan  # noqa: E402
from sevarth.data import Data  # noqa: E402
from sevarth.think import Mind  # noqa: E402

T = tables()


def flat(v):
    if isinstance(v, (int, float)):
        return [v], []
    if isinstance(v, str):
        return [], [v]
    return [r[1] or 0 for r in v or [] if isinstance(r, (list, tuple))], [r[0] if isinstance(r, (list, tuple)) else r for r in v or []]


def right(want, got, kind):
    """Does the figure of the answer agree with the rows of the SELECT?"""
    ns, ks = flat(got)
    eq = lambda a, b: abs((a or 0) - (b or 0)) <= max(.006 * abs(b or 0), .06)
    want = [[x if isinstance(x, str) or not i and len(r) > 1 else x or 0 for i, x in enumerate(r)] for r in want] or [[0]]
    one = want[0]
    if len(want) == 1 and len(one) == 1:
        if isinstance(one[0], str):
            return one[0] in ks[:1]
        return not one[0] and not ns and not ks or len(ns) == 1 and eq(ns[0], one[0]) or len(ns) > 1 and kind in ("total", "list", "stock") and eq(sum(ns), one[0])
    if len(want) == 1:
        return ks[:1] == one[:1] and eq(ns[0], one[1]) if isinstance(one[0], str) else sorted(ns) == sorted(one)
    if len(one) == 1:
        return sorted(k for k in ks if k) == sorted(r[0] for r in want if r[0])
    return {k: n for k, n in zip(ks, ns) if k} == {r[0]: r[1] for r in want if r[0]}


class Questions(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.data = Data(T, TODAY)
        cls.mind = Mind(cls.data)

    def ask(self, q, state=None):
        p = self.mind.read(q, state)
        return p, Answer(self.data, self.mind, "hi" if re.search("[\u0900-\u097f]", q) else "en").run(p)

    def test_levels_for_each_month_come_from_earlier_years(self):
        rows = [("Coat", "2024-01", 100), ("Coat", "2025-01", 300), ("Coat", "2026-01", 200), ("Coat", "2024-02", 80), ("Coat", "2025-02", 20), ("Coat", "2026-02", 50)]

        class Few:
            def rows(self, sql, a=()):
                return [], rows
        h = plan.Months(Few(), "2027-01-01")
        jan, feb = plan.no("2027-01"), plan.no("2027-02")
        self.assertEqual([200, 300, 100], h.past("Coat", jan, h.now))
        self.assertAlmostEqual((200 * 3 + 300 * 2 + 100) / 6, h.usual("Coat", jan, h.now))
        self.assertEqual(300, h.least("Coat", jan, h.now))
        self.assertEqual(150, h.least("Coat", feb, h.now))      # half of January
        self.assertAlmostEqual(300 + (50 * 3 + 20 * 2 + 80) / 6, h.most("Coat", jan, h.now))
        self.assertEqual([300, 100], h.past("Coat", jan, plan.no("2026-01")))      # the test on the past knows only what was known then

    def test_levels_and_forecast_answer_for_each_month(self):
        p, a = self.ask("minimum and maximum stock of sari for each month this year")
        self.assertEqual(("plan", 12), (p.kind, len(a["value"])))
        self.assertTrue(all(lo <= hi for _, lo, hi in a["value"]))
        p, a = self.ask("and coat?", p.state())
        self.assertEqual(("plan", ["Coat"]), (p.kind, p.where["item"]))
        p, a = self.ask("forecast of saris for next 6 months")
        self.assertEqual(6, len(a["value"]))

    def test_who_asks_and_what_is_here(self):
        for q, k, a in (("who am i", "who", "You are **Admin**"), ("मैं कौन हूं", "who", "आप **Admin** हैं"), ("mera naam kya hai", "who", "Admin"), ("what can i do here", "may", "See stock"), ("my role", "may", "Admin"),
                        ("who is the admin", "users", "Admin"), ("how many users are there", "users", "**3**"), ("when was the last backup", "backup", "31-12-2026"), ("which version is this", "version", "9.9"),
                        ("do you work without internet", "net", "No internet"), ("what is the name of this organisation", "org", "Test Trust"), ("how many days until diwali", "feast", "301 days"), ("what is new today", "today", "no entry for today"),
                        ("i dont understand", "lost", "step by step"), ("how old is the data", "data", "2021")):
            p, got = self.ask(q)
            self.assertEqual(("me", k), (p.kind, p.extra.get("ask")), q)
            self.assertIn(a, got["text"], q)
        p, got = self.ask("how many entries did i make")
        self.assertEqual(self.data.one("SELECT (SELECT COUNT(DISTINCT id) FROM sent) + (SELECT COUNT(DISTINCT id) FROM received)"), got["value"])
        for q in ("how do i enter goods received", "how do i change my password", "who entered the most entries", "how much did we give today", "when did babina last get something"):
            self.assertNotEqual("me", self.ask(q)[0].kind, q)

    def test_every_question_to_press_has_an_answer(self):
        from sevarth import offer
        for lang in ("en", "hi"):
            me = Answer(self.data, self.mind, lang)
            for b in offer.load():
                q = offer._fill(me, b, {})
                p = self.mind.read(q)
                # The invented register has only four of the help topics
                self.assertTrue(p.kind == "guide" or offer.works(me, q), f"{q}: {p.kind} {p.unknown}")

    def test_what_is_not_understood_offers_the_nearest(self):
        for q, want in (("print", "How do I print a gate pass?"), ("which employee works hardest", "Who entered the most entries?"), ("asdfgh", "What should we buy now?"), ("who won the cricket match yesterday evening", None)):
            p, a = self.ask(q)
            self.assertTrue(a.get("next"), q)
            want and self.assertIn(want, a["next"], q)
        self.assertTrue(self.ask("asdfgh")[1]["pick"])

    def test_the_time_to_come(self):
        p, a = self.ask("can we donate 100000 saris next month")
        have = self.data.one("SELECT in_stock FROM stock WHERE item = 'Sari'")
        self.assertEqual(("enough", have - 100000), (p.extra["ask"], a["value"]))
        self.assertIn("**No. Sari:**", a["text"])
        # Goes on with the goods and the months of the answer before
        p, a = self.ask("what should we buy for next 6 months")
        p, a = self.ask("how much will it cost?", p.state())
        self.assertEqual(("money", 1), (p.extra["ask"], len(p.times)))
        p, a = self.ask("when will coat finish")
        p, a = self.ask("how much to order?", p.state())
        self.assertEqual(("buy", ["Coat"]), (p.extra["ask"], p.where.get("item")))
        # Twice as much can never mean less to buy
        p, a = self.ask("what should we buy for next 3 months")
        q, b = self.ask("what if twice as much is given in next 3 months")
        usual = dict(a["value"])
        self.assertTrue(all(n >= usual[i] for i, n in b["value"]))

    def test_every_offered_question_is_understood(self):
        for start in ("forecast", "what should we buy now", "sari forecast", "when will coat finish", "budget", "what if donation doubles", "will donation increase next year", "which month will be busiest", "how accurate is the forecast", "अनुमान", "साड़ी कब खत्म होगी"):
            seen, todo = set(), [start]
            while todo:
                q = todo.pop()
                if q not in seen:
                    seen.add(q)
                    p, a = self.ask(q)
                    self.assertIn(p.kind, ("plan", "suggest"), q)
                    self.assertFalse(p.unknown, q)
                    todo += a.get("next", [])

    def test_the_calculation_is_explained_with_the_figures_of_the_answer(self):
        p, a = self.ask("minimum and maximum stock of sari for each month")
        q, b = self.ask("how are you calculating min and max", p.state())
        self.assertEqual(("how", ["Sari"]), (q.extra["ask"], q.where["item"]))
        self.assertEqual(a["value"][0][1:], b["value"])
        q, b = self.ask("why so much?", q.state())
        self.assertEqual("levels", q.extra["about"])
        p, a = self.ask("how many saris should we buy for the next 3 months")
        q, b = self.ask("how did you calculate this", p.state())
        self.assertEqual(("buy", a["value"][0][1]), (q.extra["about"], b["value"]))

    def test_the_future_keeps_to_the_rights(self):
        less = {k: v for k, v in T.items() if k != "stock"}
        less["info"] = {"columns": ["key", "value"], "rows": [["reports", "1"], ["values", ""], ["stock", ""], ["own", ""]]}
        d = Data(less, TODAY)
        m = Mind(d)
        for q in ("what should we buy now", "is the stock enough for next month", "budget for next year", "which items will finish first"):
            self.assertTrue(Answer(d, m, "en").run(m.read(q)).get("denied"), q)
        self.assertNotIn("Rs.", Answer(d, m, "en").run(m.read("forecast for next 3 months"))["text"])

    def test_every_question_of_the_list(self):
        db = sqlite3.connect(":memory:")
        for n, t in T.items():
            db.execute(f"CREATE TABLE {n} ({', '.join(t['columns'])})")
            db.executemany(f"INSERT INTO {n} VALUES ({', '.join('?' * len(t['columns']))})", t["rows"])
        for line in open(os.path.join(HERE, "questions.txt"), encoding="utf-8"):
            if line.startswith("#") or " | " not in line:
                continue
            q, want = line.strip().split(" | ", 1)
            with self.subTest(q):
                p, a = self.ask(q)
                if want.startswith("="):
                    self.assertIn(f"plan:{p.extra['ask']}" if ":" in want else p.kind, want[1:].split(","), a["text"])
                else:
                    want = db.execute(want).fetchall()
                    self.assertTrue(right(want, a.get("value"), p.kind), f"{want[:5]} is not {str(a.get('value'))[:200]}\n{p}")

    def test_short_questions_go_on_from_the_one_before(self):
        p, _ = self.ask("how many saris went to babina last year")
        p, _ = self.ask("and coat?", p.state())
        self.assertEqual({"place": ["Babina"], "item": ["Coat"]}, p.where)
        p, _ = self.ask("in 2024-25?", p.state())
        self.assertEqual(("2024-25", ["Coat"]), (p.times[0]["label"], p.where["item"]))
        p, _ = self.ask("by month", p.state())
        self.assertEqual(("trend", "month"), (p.kind, p.group))
        p, _ = self.ask("kambal kitna bacha hai", p.state())
        self.assertEqual(("stock", [], None), (p.kind, p.times, p.where.get("place")), "a full question starts afresh")

    def test_what_was_not_understood_is_said(self):
        _, a = self.ask("how many saris did we give on diwali")
        self.assertTrue(a["text"].startswith('I did not understand: "diwali"'))
        _, a = self.ask("notebok sent to lalitpr")
        self.assertIn('"lalitpr" as Lalitpur', a["text"])

    def test_mismatches_are_found(self):
        def ask(q, change=None):
            t = json.loads(json.dumps(T))
            # a clean register: everything that came in was there first
            c = t["moves"]["columns"]
            t["moves"]["rows"] = [["2021-04-01", i, 10 ** 7] for i in {r[c.index("item")] for r in t["moves"]["rows"]}]
            change and change(t)
            d = Data(t, TODAY)
            m = Mind(d)
            a = Answer(d, m).run(m.read(q))
            return a["text"], {k: n for k, n in a["value"]}
        at = T["sent"]["columns"].index
        q = "is there any mismatch in the data"
        text, got = ask(q)
        self.assertNotIn("Yes, there are mismatches", text)
        self.assertNotIn("Stock below zero", got)

        text, got = ask(q, lambda t: t["moves"]["rows"].append(["2022-01-01", "Sari", -10 ** 7 - 5]))
        self.assertIn("Yes, there are mismatches", text)
        self.assertIn("Sari: short by 5, first on 01-01-2022", text)

        def twice(t):
            first = next(r for r in t["sent"]["rows"] if r[at("quantity")] >= 10)[at("id")]
            for r in [list(r) for r in t["sent"]["rows"] if r[at("id")] == first]:
                r[at("id")], r[at("vr")] = 99999, "BL-TWICE"
                t["sent"]["rows"].append(r)
        text, got = ask(q, twice)
        self.assertEqual(1, got["Gate pass number used twice"])
        self.assertIn("BL-TWICE", text)

        def less(t):
            r = next(r for r in t["stock"]["rows"] if r[0] == "Sari")
            r[t["stock"]["columns"].index("in_stock")] += 7
        self.assertIn("Received minus given is not the stock", ask(q, less)[0])

    def test_the_place_in_the_sheet(self):
        p, a = self.ask("where is the issue in the sheet that was imported")
        for s in ('**Sari**: tab "clothes", row 4, 12-04-2023, short by 30. The next 200 came on 20-04-2023 (row 5).', "2023-24 SUMMARY 400, tabs 190", 'tab "blankets", row 12: Date is missing.', 'Rows not taken over**: tab "blankets", row 13', '(1): two rows', 'tab "clothes", rows 6, 7, 25-04-2023: Sari 20'):
            self.assertIn(s, a["text"])
        self.assertNotIn("**Coat** (row 27)", a["text"], "SUMMARY agrees there")
        # "where?" after the check, and only for what was asked
        p, _ = self.ask("any mismatch in coat")
        p, a = self.ask("where", p.state())
        self.assertEqual({"item": ["Coat"]}, p.where)
        self.assertNotIn("short by", a["text"])
        _, a = self.ask("if i upload a new sheet will it replace the data")
        self.assertIn("never replaces", a["text"])

    def test_where_to_give_next(self):
        _, a = self.ask("where can the donation be done in the coming month")
        self.assertIn("February 2027", a["text"])
        got = {r[0]: r[1] for r in a["value"]}
        cols = T["sent"]["columns"]
        rows = [dict(zip(cols, r)) for r in T["sent"]["rows"] if r[cols.index("month")].endswith("-02")]
        for place, usual in got.items():
            mine = [r for r in rows if r["place"] == place]
            self.assertEqual(round(sum(r["quantity"] for r in mine) / len({r["fy"] for r in mine})), usual, place)
        self.assertNotIn("Not recorded", got)
        self.assertIn("March 2027", self.ask("where should we give saris in march")[1]["text"])

    def test_talk(self):
        for q, a in (("what is 25*480", "12,000"), ("15% of 2000", "300"), ("what is today's date", "Friday, 1 January 2027"), ("i want to die", "14416"), ("2024-25", None), ("12/5", "2.4"), ("10 / 0", None), ("2025-26 - 2024-25", None)):
            p, got = self.ask(q)
            if a:
                self.assertIn(a, got["text"], q)
            else:
                self.assertNotEqual("talk", p.kind, q)

    def test_topics_file(self):
        from sevarth import topics
        for key, t in topics.load().items():
            self.assertTrue(t["ask"] and t["en"] and t["hi"], key)
            for name in t["ask"]:
                self.assertIn(key, [topics.find("what is " + " ".join(name))] + ([key] if len(name) > 2 else []) + [topics.find(" ".join(name))], f"{key}: {name}")
            for q in t["next"] or []:
                p, a = self.ask(q)
                self.assertNotIn(p.kind, ("unknown", "talk"), q)
                self.assertEqual([], p.unknown, q)
        self.assertNotIn("Rs.", topics.live(Answer(Data({**T, "info": {"columns": ["key", "value"], "rows": []}}, TODAY), self.mind), "sent"), "no values without the right")

    def test_a_topic_goes_on(self):
        p, a = self.ask("what is a gate pass")
        self.assertIn("newest is gate pass", a["text"])
        p, a = self.ask("tell me more", p.state())
        self.assertIn("1. ", a["text"])
        _, a = self.ask("difference between stock and opening stock")
        self.assertTrue("**Stock**" in a["text"] and "**Opening stock**" in a["text"])

    def test_without_rights_there_is_no_answer(self):
        few = {k: v for k, v in T.items() if k not in ("stock", "moves", "prices", "outlook", "forecast", "findings")}
        few["info"] = {"columns": ["key", "value"], "rows": [["values", ""], ["reports", ""], ["own", "1"]]}
        d = Data(few, TODAY)
        m = Mind(d)
        for q in ("how much stock of sari", "value of saris given", "price of sari", "what must we order now"):
            self.assertTrue(Answer(d, m).run(m.read(q)).get("denied"), q)
        self.assertIn("only your own entries", Answer(d, m).run(m.read("how many saris were given"))["text"])

    def test_the_data_can_only_be_read(self):
        for sql in ("DELETE FROM sent", "DROP TABLE sent", "ATTACH '/tmp/x.db' AS x", "PRAGMA table_info(sent)", "CREATE TABLE x (a)"):
            with self.assertRaises(sqlite3.DatabaseError, msg=sql):
                self.data.rows(sql)
        with self.assertRaises(sqlite3.OperationalError):
            self.data.rows("WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n) SELECT SUM(i) FROM n", seconds=.2)


class Program(unittest.TestCase):
    """main.py as Laravel starts it."""

    def run_it(self, q, **more):
        ask = {"question": q, "lang": "en", "today": TODAY, "tables": T, **more}
        r = subprocess.run([sys.executable, "-X", "utf8", os.path.join(HERE, "..", "main.py")], input=json.dumps(ask).encode(), capture_output=True, timeout=60)
        lines = [json.loads(x) for x in r.stdout.decode().splitlines()]
        return [x["step"] for x in lines if "step" in x], lines[-1]

    def model(self, replies):
        """A stand-in for Ollama that gives these replies one after the other."""
        seen = []

        class Handler(BaseHTTPRequestHandler):
            def do_POST(self):
                seen.append(json.loads(self.rfile.read(int(self.headers["Content-Length"]))))
                b = json.dumps({"message": {"role": "assistant", "content": replies.pop(0)}}).encode()
                self.send_response(200)
                self.send_header("Content-Length", str(len(b)))
                self.end_headers()
                self.wfile.write(b)

            def log_message(self, *a):
                pass

        s = HTTPServer(("127.0.0.1", 0), Handler)
        threading.Thread(target=s.serve_forever, daemon=True).start()
        self.addCleanup(s.server_close)
        self.addCleanup(s.shutdown)
        return {"mode": "local", "url": f"http://127.0.0.1:{s.server_port}", "name": "test", "seconds": 30}, seen

    def test_answer_and_state(self):
        steps, end = self.run_it("साड़ी का स्टॉक कितना है", lang="hi")
        self.assertEqual(["read", "count"], steps)
        self.assertEqual(("python", "stock"), (end["answer"]["by"], end["answer"]["state"]["kind"]))

    def test_the_model_writes_sql_and_gets_a_second_try(self):
        m, seen = self.model(['{"sql": "SELECT colour FROM sent"}', '{"sql": "SELECT COUNT(DISTINCT remark) AS remarks FROM sent"}', "There are 0 remarks."])
        steps, end = self.run_it("how many saris have a zigzag pattern", model=m)
        self.assertEqual(["read", "count", "query", "again", "write"], steps)
        self.assertEqual(("model", "There are 0 remarks.", [[0]]), (end["answer"]["by"], end["answer"]["text"], end["answer"]["value"]))
        self.assertIn("no such column", seen[1]["messages"][-1]["content"])

    def test_the_model_cannot_write_and_is_not_asked_without_need(self):
        m, seen = self.model(['{"sql": "DELETE FROM sent"}'] * 4)
        _, end = self.run_it("how many saris have a zigzag pattern", model=m)
        self.assertEqual("python", end["answer"]["by"])
        seen.clear()
        self.run_it("how many saris were given", model=m)
        self.assertEqual([], seen)

    def test_a_number_takes_an_offered_question(self):
        ask = {"lang": "en", "tables": T, "today": TODAY, "offers": ["Who am I?", "How many Sari are in stock?"]}
        sys.path.insert(0, os.path.dirname(HERE))
        import main
        main.step = lambda s: None
        self.assertEqual("stock", main.answer({**ask, "question": "2"})["kind"])
        self.assertEqual("me", main.answer({**ask, "question": "the first one"})["kind"])

    def test_the_model_talks_about_the_world_outside(self):
        m, _ = self.model(['{"sql": "", "reply": "Paris."}'])
        _, end = self.run_it("what is the capital of France", model=m)
        self.assertEqual(("Paris.", True, "model"), (end["answer"]["text"], end["answer"]["general"], end["answer"]["by"]))

    def test_a_model_that_is_gone_does_not_stop_the_answer(self):
        _, end = self.run_it("how many saris have a zigzag pattern", model={"mode": "local", "url": "http://127.0.0.1:9", "name": "x"})
        self.assertEqual("python", end["answer"]["by"])
        self.assertIn("model_error", end["answer"])


if __name__ == "__main__":
    unittest.main()
