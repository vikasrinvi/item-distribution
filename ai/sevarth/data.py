"""The register as a small database in memory.

Laravel sends only what the user may see, so nothing here has to decide about rights. The database is thrown away after
the answer, and an authorizer allows reading only, also for SQL that a language model wrote.
"""
import sqlite3
import time

READ = {sqlite3.SQLITE_SELECT, sqlite3.SQLITE_READ, sqlite3.SQLITE_FUNCTION, getattr(sqlite3, "SQLITE_RECURSIVE", 33)}


class Data:
    def __init__(self, tables: dict, today: str):
        self.today = today
        self.db = sqlite3.connect(":memory:")
        self.columns = {}
        for name, t in tables.items():
            cols = t["columns"]
            self.columns[name] = cols
            self.db.execute(f'CREATE TABLE {name} ({", ".join(cols)})')
            self.db.executemany(f'INSERT INTO {name} VALUES ({", ".join("?" * len(cols))})', t["rows"])
        self.db.commit()
        self.db.set_authorizer(self._allow)

    @staticmethod
    def _allow(action, a, b, *_):
        if action not in READ or (action == sqlite3.SQLITE_FUNCTION and (b or "").lower() in ("load_extension", "randomblob", "zeroblob")):
            return sqlite3.SQLITE_DENY
        return sqlite3.SQLITE_OK

    def has(self, table: str) -> bool:
        return table in self.columns

    def rows(self, sql: str, args=(), most: int = 5000, seconds: float = 8.0):
        """(column names, rows). A query that runs too long is stopped."""
        end = time.monotonic() + seconds
        self.db.set_progress_handler(lambda: 1 if time.monotonic() > end else 0, 20000)
        try:
            c = self.db.execute(sql, args)
            return [d[0] for d in c.description or []], c.fetchmany(most)
        finally:
            self.db.set_progress_handler(None, 0)

    def one(self, sql: str, args=()):
        r = self.rows(sql, args, 1)[1]
        return r[0][0] if r else None

    def list(self, sql: str, args=()):
        return [r[0] for r in self.rows(sql, args)[1]]
