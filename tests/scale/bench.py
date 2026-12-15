#!/usr/bin/env python3
"""Measures the queries Clanbite runs at scale against the seeded throwaway database, before and after each fix.

For every query it prints the rows MySQL actually read (the sum of the session's Handler_read_* counters, which does not depend on how big
the cache is), the time, and the EXPLAIN plan. Rows read is the number to compare; times are indicative.

    MYSQL / MYSQL_ARGS   as in seed.sh        DB   database (must end in _scale_test, default clanbite_scale_test)
    python3 tests/scale/bench.py [filter]     optional text: only run cases whose name contains it

Needs the data from seed.sh. The avatar-repair case adds and removes marker rows in wp_usermeta (it cleans up after itself).
"""
import os
import random
import re
import shlex
import subprocess
import sys
import time

MYSQL = os.environ.get("MYSQL", "mysql")
ARGS = shlex.split(os.environ.get("MYSQL_ARGS", ""))
DB = os.environ.get("DB", "clanbite_scale_test")
if not DB.endswith("_scale_test"):
    sys.exit("Refusing: DB must end in _scale_test (got %s)." % DB)


def run(sql):
    p = subprocess.run([MYSQL] + ARGS + [DB, "-N", "-e", sql], capture_output=True, text=True)
    err = "\n".join(l for l in p.stderr.splitlines() if "[Warning]" not in l).strip()
    return p.stdout, err


def bench(name, sql, explain=True):
    started = time.time()
    out, err = run("SET SESSION sql_mode=''; " + sql + "; SHOW SESSION STATUS LIKE 'Handler_read_%';")
    elapsed = (time.time() - started) * 1000
    rows = sum(int(n) for _, n in re.findall(r"Handler_read_(first|key|last|next|prev|rnd|rnd_next)\s+(\d+)", out)) - 1 if out else -1
    plan = ""
    if explain:
        o, _ = run("EXPLAIN " + sql)
        cols = [l.split("\t") for l in o.splitlines() if l]
        plan = " | ".join("/".join(x for x in (c[2], c[3], c[5], c[6]) if x not in ("NULL", "")) for c in cols if len(c) > 6)[:230]
    print("%-44s rows_read=%10s  %7.0f ms  %s" % (name, "{:,}".format(rows), elapsed, err[:70]))
    if plan:
        print("      plan: " + plan)


WANT = sys.argv[1] if len(sys.argv) > 1 else ""


def case(name, sql, explain=True):
    if WANT in name:
        bench(name, sql, explain)


def main():
    # 1. Who is online (core 1.15.1). Before: scan every user's meta row. After: read the indexed presence table.
    case("online BEFORE (meta scan)", "SELECT wp_users.ID FROM wp_users INNER JOIN wp_usermeta ON (wp_users.ID=wp_usermeta.user_id) INNER JOIN wp_usermeta AS mt1 ON (wp_users.ID=mt1.user_id) WHERE wp_usermeta.meta_key='clanbite_last_active' AND (mt1.meta_key='clanbite_last_active' AND CAST(mt1.meta_value AS SIGNED)>=UNIX_TIMESTAMP()-900) GROUP BY wp_users.ID ORDER BY wp_usermeta.meta_value+0 DESC LIMIT 2000")
    case("online AFTER (presence index)", "SELECT user_id FROM wp_clanbite_presence WHERE seen >= UNIX_TIMESTAMP()-900 ORDER BY seen DESC LIMIT 2000")

    # 2. Forum topic list in a very large forum (Forums 1.5.1; needs the forum_list index from the forums schema).
    topics = "SELECT t.*, lr.author_id AS last_poster_author_id FROM wp_clanbite_forum_topics AS t LEFT JOIN wp_clanbite_forum_replies AS lr ON lr.id=t.last_reply_id WHERE t.forum_id=%d AND t.status<>'trash' ORDER BY t.pinned DESC, t.last_reply_at DESC, t.id DESC LIMIT 20 OFFSET %d"
    case("forum topics, small forum, page 1", topics % (7, 0))
    case("forum topics, big forum, page 1", topics % (1, 0))
    case("forum topics, big forum, page 500", topics % (1, 10000))
    case("forum topic count, big forum", "SELECT COUNT(*) FROM wp_clanbite_forum_topics WHERE forum_id=1 AND status<>'trash'")

    # 3. Forum statistics (cached and rebuilt by one request at a time).
    case("forum stats: replies published", "SELECT COUNT(*) FROM wp_clanbite_forum_replies WHERE status='publish'")
    case("forum stats: distinct posters", "SELECT COUNT(DISTINCT NULLIF(author_id,0)) FROM wp_clanbite_forum_replies WHERE status='publish'")

    # 4. Searching players as you type. Before: any part of three columns. After (more than 100,000 accounts): the start of indexed ones.
    case("user search BEFORE *term*", "SELECT ID FROM wp_users WHERE (user_login LIKE '%ayer4242%' OR user_nicename LIKE '%ayer4242%' OR display_name LIKE '%ayer4242%') ORDER BY display_name ASC LIMIT 30")
    case("user search AFTER term* (indexed)", "SELECT ID FROM wp_users WHERE (user_login LIKE 'player4242%' OR user_nicename LIKE 'player4242%') ORDER BY display_name ASC LIMIT 30")

    # 5. Feed page counts (Social Kit 1.10.1). Before: count every match. After: stop at a cap of 5,000.
    for friends in (50, 500, 5000):
        random.seed(friends)
        ids = ",".join(str(random.randint(1001, 501000)) for _ in range(friends))
        where = "p.author_id IN (%s) AND p.visibility IN ('public','members')" % ids
        case("home feed, %d friends: one page" % friends, "SELECT p.* FROM wp_clanbite_social_posts p WHERE %s ORDER BY p.created_at DESC, p.id DESC LIMIT 20" % where, explain=(friends == 500))
        case("home feed, %d friends: count BEFORE" % friends, "SELECT COUNT(*) FROM wp_clanbite_social_posts p WHERE " + where, explain=False)
        case("home feed, %d friends: count AFTER (cap)" % friends, "SELECT COUNT(*) FROM (SELECT 1 FROM wp_clanbite_social_posts p WHERE %s LIMIT 5000) c" % where, explain=False)
    case("broad count BEFORE (all public posts)", "SELECT COUNT(*) FROM wp_clanbite_social_posts p WHERE p.visibility='public'", explain=False)
    case("broad count AFTER (cap)", "SELECT COUNT(*) FROM (SELECT 1 FROM wp_clanbite_social_posts p WHERE p.visibility='public' LIMIT 5000) c", explain=False)

    # 6. The background avatar repair. Before: "has no marker yet" gets slower as it finishes. After: a cursor moves forward by ID.
    before = "SELECT wp_users.ID FROM wp_users INNER JOIN wp_usermeta ON (wp_users.ID=wp_usermeta.user_id) LEFT JOIN wp_usermeta AS mt1 ON (wp_users.ID=mt1.user_id AND mt1.meta_key='clanbite_image_sizes_rebuilt') WHERE wp_usermeta.meta_key='clanbite_player_avatar_id' AND mt1.user_id IS NULL GROUP BY wp_users.ID LIMIT 10"
    case("avatar repair BEFORE (nothing done yet)", before)
    if WANT in "avatar repair BEFORE (99.98% done)":
        run("DELETE FROM wp_usermeta WHERE meta_key='clanbite_image_sizes_rebuilt'; INSERT INTO wp_usermeta (user_id,meta_key,meta_value) SELECT user_id,'clanbite_image_sizes_rebuilt','1' FROM wp_usermeta WHERE meta_key='clanbite_player_avatar_id' AND umeta_id%5000<>0")
        bench("avatar repair BEFORE (99.98% done)", before)
        run("DELETE FROM wp_usermeta WHERE meta_key='clanbite_image_sizes_rebuilt'")
    case("avatar repair AFTER (cursor, start)", "SELECT user_id FROM wp_usermeta WHERE user_id > 1000 AND meta_key='clanbite_player_avatar_id' ORDER BY user_id ASC LIMIT 10")
    case("avatar repair AFTER (cursor, near end)", "SELECT user_id FROM wp_usermeta WHERE user_id > 499000 AND meta_key='clanbite_player_avatar_id' ORDER BY user_id ASC LIMIT 10")

    # 7. The notification bell for one member.
    case("bell: unread count for one member", "SELECT COUNT(*) FROM wp_clanbite_notifications WHERE user_id=250000 AND is_read=0 AND status='active'")


if __name__ == "__main__":
    _, problem = run("SELECT 1 FROM wp_users LIMIT 1")
    if problem:
        sys.exit("Cannot read %s (%s). Run setup.sh and seed.sh first." % (DB, problem[:100]))
    main()
