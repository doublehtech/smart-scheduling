import pytest

from app.tools.sql_guard import SqlRejected, validate


def test_select_on_view_ok_and_limit_added():
    out = validate("SELECT u.display_name FROM ai_users u WHERE u.role_code = 'BARISTA'")
    assert out.endswith("LIMIT 101")


def test_existing_limit_kept():
    assert validate("SELECT id FROM ai_users LIMIT 5;") == "SELECT id FROM ai_users LIMIT 5"


def test_keyword_inside_string_is_fine():
    validate("SELECT id FROM ai_requests WHERE reason LIKE '%delete users;%'")


@pytest.mark.parametrize("sql", [
    "SELECT password_hash FROM users",
    "SELECT * FROM ai_users, users",
    "SELECT * FROM ai_users; DROP TABLE users",
    "DELETE FROM ai_users",
    "UPDATE ai_users SET display_name='x'",
    "SELECT * FROM information_schema.tables",
    "SELECT SLEEP(5)",
    "SELECT 1 -- x",
    "SELECT /* x */ 1",
    "SELECT * FROM ai_users INTO OUTFILE 'x'",
    "SELECT @@version",
    "SELECT * FROM audit_logs",
    "",
])
def test_rejected(sql):
    with pytest.raises(SqlRejected):
        validate(sql)
