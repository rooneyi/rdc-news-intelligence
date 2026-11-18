"""Store article publication dates when a crawler source provides them.

Revision ID: 002
Revises: 001
Create Date: 2026-11-10
"""
from typing import Sequence, Union

from alembic import op

revision: str = "002"
down_revision: Union[str, None] = "001"
branch_labels: Union[str, Sequence[str], None] = None
depends_on: Union[str, Sequence[str], None] = None


def upgrade() -> None:
    op.execute("ALTER TABLE articles ADD COLUMN IF NOT EXISTS published_at TEXT")


def downgrade() -> None:
    op.execute("ALTER TABLE articles DROP COLUMN IF EXISTS published_at")
