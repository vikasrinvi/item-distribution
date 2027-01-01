"""An invented register with the item and place names of the software, always the same, for the tests."""
import json
import os
import random
from datetime import date, timedelta

TODAY = "2027-01-01"
HERE = os.path.dirname(__file__)
PRICE = {"Sari": 400, "Coat": 475, "Ladies suit": 250, "Pant & shirt": 200, "Mask": 5, "Note book": 25, "Blanket": 300, "Printed blanket": 350, "Shawl": 250, "T-shirt": 120}
PEOPLE = ["Ramesh Kumar", "Sunita Devi", "Mohan Lal"]


def tables() -> dict:
    r = random.Random(7)
    n = json.load(open(os.path.join(HERE, "names.json"), encoding="utf-8"))
    of, items = n["of"], [i for i, _ in n["item"] if i in n["of"]]
    places = [p for p, _ in n["place"]]
    fy = lambda d: (lambda y: f"{y}-{(y + 1) % 100:02d}")(d.year if d.month > 3 else d.year - 1)
    price = lambda i: PRICE.get(i, 50)
    sent, received, moves, d, no = [], [], {}, date(2021, 5, 1), 0

    def move(d, i, q):
        moves[d.isoformat(), i] = moves.get((d.isoformat(), i), 0) + q

    kinds = [("opening", date(2021, 4, 30), i, 500) for i in items] + [("purchase", date(y, m, 5), i, 20 * r.randint(20, 90)) for y in range(2021, 2027) for m in (5, 8, 11, 12) for i in items if r.random() < .7]
    kinds += [("return", date(y, 12, 20), r.choice(items), r.randint(2, 9)) for y in range(2022, 2027)]
    for k, (kind, day, i, q) in enumerate(kinds, 1):
        received.append([k, day.isoformat(), fy(day), day.isoformat()[:7], f"GR{k}", kind, i, of[i][0], of[i][1], r.choice([None, "Panipat blanket supplier"]) if kind == "purchase" else None, None, None, q, of[i][2], "Admin", None])
        move(day, i, q)
    while d.isoformat() <= TODAY:
        d += timedelta(r.randint(1, 6))
        if d.isoformat() >= TODAY:
            break
        no += 1
        p, who = r.choice(places), r.choice(PEOPLE + [None])
        for i in r.sample(items[:-1], r.randint(1, 4)):
            q, f = r.randint(1, 60) * (10 if i == "Note book" else 1), price(i)
            iso = d.isoformat()
            sent.append([no, iso, fy(d), iso[:7], f"BL{iso[2:4]}{d.month}-{no}", no, i, of[i][0], of[i][1], p, "temple" if "temple" in p else "other", None, who, None, who, q, of[i][2], f, f * q, None, None, r.choice(["pending", "delivered"]) if d.year == 2026 else None, "Admin", 0, None])
            move(d, i, -q)
    have = {}
    for (_, i), q in moves.items():
        have[i] = have.get(i, 0) + q
    names = [[k, a, b, 1] for k in ("item", "place", "category", "department") for a, b in n[k]] + [["person", p, None, 1] for p in PEOPLE] + [["supplier", "Panipat blanket supplier", None, 1], ["user", "Admin", None, 1]]
    t = lambda cols, rows: {"columns": cols.split(), "rows": rows}
    return {
        "sent": t("id date fy month vr gate_pass item category department place place_type district requested_by received_by person quantity unit price value vehicle driver delivery entered_by direct remark", sent),
        "received": t("id date fy month vr kind item category department supplier place bill_no quantity unit entered_by remark", received),
        "drafts": t("id date status place item quantity", [[9001, "2026-12-30", "draft", "Babina", "Sari", 5]]),
        "stock": t("item category department in_stock minimum unit price pack active", [[i, of[i][0], of[i][1], 0 if i == "B-PEP machine" else have[i], None, of[i][2], price(i), None, 1] for i in items]),
        "moves": t("date item quantity", [[a, b, q] for (a, b), q in sorted(moves.items())]),
        "prices": t("item price from_date to_date", [[i, price(i) - 10, "2021-04-01", "2024-03-31"] for i in items] + [[i, price(i), "2024-04-01", None] for i in items]),
        "outlook": t("item have need lasts_until to_order state", [[i, have[i], 400, "Mar 2027", max(0, 400 - have[i]), "soon" if have[i] < 400 else "ok"] for i in items]),
        "forecast": t("month expected low high figure error", [["2027-02", 1000, 500, 1500, "value", .3]]),
        "findings": t("kind text more", []),
        "names": t("kind name hindi active", names),
        # the file most entries came from: the tab "clothes" with one row that gives out too much, one row twice, one unclear date
        "sheet_rows": t("file tab row_no side date item quantity place gate_pass level used note", [
            ["old.xls", "clothes", 3, "received", "2023-04-10", "Sari", 100, None, None, "ok", 1, ""],
            ["old.xls", "clothes", 4, "sent", "2023-04-12", "Sari", 130, "Babina", None, "ok", 1, ""],
            ["old.xls", "clothes", 5, "received", "2023-04-20", "Sari", 200, None, None, "ok", 1, ""],
            ["old.xls", "clothes", 6, "sent", "2023-04-25", "Sari", 20, "Babina", None, "ok", 1, ""],
            ["old.xls", "clothes", 7, "sent", "2023-04-25", "Sari", 20, "Babina", None, "ok", 1, ""],
            ["old.xls", "blankets", 8, "sent", "2023-04-26", "Sari", 10, "Babina", 51, "ok", 1, ""],
            ["old.xls", "blankets", 9, "sent", "2023-04-26", "Sari", 10, "Babina", 52, "ok", 1, ""],
            ["old.xls", "blankets", 12, "sent", "2023-05-01", "Coat", 5, "Babina", None, "check", 1, "Date is missing."],
            ["old.xls", "blankets", 13, "sent", "2023-05-01", "Coat", 5, "Babina", None, "check", 0, "A repeat."]]),
        "sheet_summary": t("item fy quantity row_no tabs", [["Sari", "2023-24", 400, 21, 190], ["Coat", "2023-24", 5, 27, 5]]),
        "guide": t("key title steps notes url find", [[k, a, "One\nTwo", "", None, f"{k} {a} {b}"] for k, a, b in (("login", "Sign in, language and password", "password pin login change पासवर्ड"), ("fix", "I made a mistake. What now?", "wrong entry correct cancel delete गलत"), ("sent", "Enter goods sent", "new entry gate pass print vr number"), ("lists", "Items, places and other lists", "add new item सामान"))]),
        "info": t("key value", [["organisation", "Test Trust"], ["values", "1"], ["stock", "1"], ["reports", "1"], ["own", ""], ["me_name", "Admin"], ["me_role", "Admin"], ["me_admin", "1"], ["me_all", "1"], ["me_departments", ""], ["me_may", "See stock\nSee reports"], ["admins", "Admin"], ["users", "3"], ["version", "9.9"], ["backup", "31-12-2026"]]),
    }
