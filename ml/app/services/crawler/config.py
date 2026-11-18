from __future__ import annotations

import os
from dataclasses import dataclass, field
from dotenv import load_dotenv
from pathlib import Path


# Ensure env variables are loaded when running crawler CLI directly
_project_root = Path(__file__).resolve().parents[3]
_env_file = _project_root / ".env_file"
_env = _project_root / ".env"
_only = os.getenv("RDC_ENV_FILE_ONLY", "").strip().lower() in {"1", "true", "yes", "on"}
if _only:
    if _env_file.exists():
        load_dotenv(dotenv_path=_env_file, override=True)
elif _env_file.exists():
    load_dotenv(dotenv_path=_env_file, override=True)
    if _env.exists():
        load_dotenv(dotenv_path=_env, override=True)
elif _env.exists():
    load_dotenv(dotenv_path=_env, override=True)


def _env_bool(name: str, default: str = "false") -> bool:
    return os.getenv(name, default).strip().lower() in {"1", "true", "yes", "on"}


@dataclass
class HttpSettings:
    timeout_seconds: float = float(os.getenv("CRAWLER_TIMEOUT_SECONDS", 20))
    max_retries: int = int(os.getenv("CRAWLER_MAX_RETRIES", 3))
    backoff_initial: float = float(os.getenv("CRAWLER_BACKOFF_INITIAL", 0.5))
    backoff_multiplier: float = float(os.getenv("CRAWLER_BACKOFF_MULTIPLIER", 2.0))
    backoff_max: float = float(os.getenv("CRAWLER_BACKOFF_MAX", 10.0))
    respect_retry_after: bool = os.getenv("CRAWLER_RESPECT_RETRY_AFTER", "true").lower() == "true"
    follow_redirects: bool = os.getenv("CRAWLER_FOLLOW_REDIRECTS", "true").lower() == "true"
    user_agent: str = os.getenv("CRAWLER_USER_AGENT", "RDCNewsCrawler/1.0")
    # Ne pas brûler des minutes sur project-syndicate etc.
    skip_on_429: bool = field(default_factory=lambda: _env_bool("CRAWLER_SKIP_ON_429", "true"))


@dataclass
class CrawlerSettings:
    data_dir: str = os.getenv("CRAWLER_DATA_DIR", "data/crawler")
    backend_endpoint: str | None = os.getenv("CRAWLER_BACKEND_ENDPOINT") or os.getenv("BACKEND_ENDPOINT") or None
    backend_token: str | None = os.getenv("CRAWLER_BACKEND_TOKEN") or os.getenv("BACKEND_TOKEN") or None
    http: HttpSettings = field(default_factory=HttpSettings)
    fetch_workers: int = int(os.getenv("CRAWL_FETCH_WORKERS", "3"))
    batch_size: int = int(os.getenv("CRAWL_BATCH_SIZE", "20"))
    dedupe_against_db: bool = field(default_factory=lambda: _env_bool("CRAWL_DEDUPE_DB", "true"))


def load_crawler_settings() -> CrawlerSettings:
    """Build crawler settings from environment variables."""
    return CrawlerSettings()
