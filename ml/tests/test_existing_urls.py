"""Filtre des URLs déjà en base avant le téléchargement des pages (crawler du service ML)."""

import sys
import types

from app.services.crawler.existing_urls import filter_new_urls


class _Cursor:
    def __init__(self, known):
        self.known = known
        self.queries = 0

    def execute(self, _sql, params):
        self.queries += 1
        self._rows = [(u,) for u in params[0] if u in self.known]

    def fetchall(self):
        return self._rows

    def close(self):
        pass


class _Conn:
    def __init__(self, cursor):
        self._cursor = cursor
        self.closed = False

    def cursor(self):
        return self._cursor

    def close(self):
        self.closed = True


def _install(monkeypatch, factory):
    module = types.ModuleType("app.db.session")
    module.get_db_connection = factory
    monkeypatch.setitem(sys.modules, "app.db.session", module)


def test_keeps_only_unknown_urls(monkeypatch):
    cursor = _Cursor({"https://a.cd/1", "https://a.cd/3"})
    conn = _Conn(cursor)
    _install(monkeypatch, lambda: conn)

    assert filter_new_urls(["https://a.cd/1", "https://a.cd/2", "", "https://a.cd/3"]) == ["https://a.cd/2"]
    assert conn.closed


def test_large_lists_are_queried_in_chunks(monkeypatch):
    cursor = _Cursor(set())
    _install(monkeypatch, lambda: _Conn(cursor))

    urls = [f"https://a.cd/{i}" for i in range(900)]

    assert filter_new_urls(urls) == urls
    assert cursor.queries == 3


def test_database_error_fails_open(monkeypatch):
    def broken():
        raise RuntimeError("base indisponible")

    _install(monkeypatch, broken)

    assert filter_new_urls(["https://a.cd/1"]) == ["https://a.cd/1"]


def test_empty_input():
    assert filter_new_urls([]) == []
    assert filter_new_urls(["", None]) == []
