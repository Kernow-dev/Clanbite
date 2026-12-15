# Measuring Clanbite at scale

A site may have hundreds of thousands of players and millions of posts, notifications and replies. A query that reads every row of a growing
table is invisible on a development site and takes the site down in production. These scripts load a **throwaway** database with a large,
deterministic data set and measure the queries Clanbite and its add-ons run, so a fix can be shown with numbers instead of guessed.

They are not part of any release zip and are not run in CI (a full seed takes several minutes and about 3 GB).

## Safety

Every script refuses a database whose name does not end in `_scale_test`. **Never seed a development or production database**: the seed
writes millions of rows and the benchmark rewrites some user meta. `setup.sh` only reads the source database (a structure-only dump).

## Use

Point the scripts at a MySQL server with environment variables (a defaults file is the easiest way when a socket path has spaces):

```
export MYSQL_ARGS="--defaults-extra-file=$HOME/.clanbite-scale.cnf"     # [client] user=… password=… host=… or socket=…
SOURCE_DB=my_dev_site tests/scale/setup.sh      # creates clanbite_scale_test with the table structure of a site that has the plugins active
USERS=500000 tests/scale/seed.sh                # fills it: players, user meta, teams, groups, matches, feed, forums, notifications, points
python3 tests/scale/bench.py                    # rows read, time and EXPLAIN plan for each query (add a word to run only matching cases)
tests/scale/teardown.sh                         # drops the database when you are done
```

`USERS` sets the size; every other table scales with it (at 500,000 players: 1M feed posts, 2M comments, 1.5M reactions and friendships,
100k forum topics with one forum holding half of them, 1M forum replies, 2M notifications, 1.5M ledger rows). The data is deterministic, so
two runs measure the same thing. Source the structure from a site that has Clanbite, Social Kit, Forums, Points and Awards active, so every
table exists.

## Reading the results

Compare **rows read**, which is the sum of the session's `Handler_read_*` counters and does not depend on cache size. Times depend on the
machine and the buffer pool, so treat them as indicative. A query that reads rows in proportion to the size of the table is the bug; a good
plan reads about as many rows as it returns.

`bench.py` holds each query twice where a fix changed it ("BEFORE" and "AFTER"), copied from the code it measures. When you change a query
in the plugin, change its copy here too, or the benchmark stops measuring what ships.

Results on 500,000 players (one machine, a 32 MB InnoDB buffer pool):

| Case | Before | After |
|---|---|---|
| Who is online | 2.9M rows, 1.8 s | 1,051 rows, 13 ms |
| Forum topic page, forum of 50k topics | 52,041 rows | 20 rows |
| Player search as you type | 500,002 rows, 170 ms | 445 rows, 9 ms |
| Feed page count, broad (all public posts) | 1,000,002 rows | 11,217 rows |
| Avatar repair batch, near the end | 535,698 rows | a bounded range (cursor) |

## The rules these numbers came from

See "Scale" in `AGENTS.md`: no unbounded query without a `Bounded by:` comment (`php tests/php/unbounded-queries.php` enforces it), no
filtering players by a user-meta value, no leading wildcard on a visitor's input, cap counts that only decide paging, index every list for its
`ORDER BY`, and batch every sweep over all rows.
