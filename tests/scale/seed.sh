#!/bin/bash
# Fills a THROWAWAY database with a large, deterministic data set (players, posts, teams, feed, forums, notifications, points) so
# queries can be measured at scale. See tests/scale/README.md. Never point this at a real or development database.
#
#   MYSQL        mysql client (default: mysql)
#   MYSQL_ARGS   connection options, e.g. "-uroot -ppass -h127.0.0.1" or "--defaults-extra-file=/path/my.cnf"
#   DB           database to fill; must end in _scale_test (default: clanbite_scale_test)
#   USERS        number of players (default 500000); every other table scales with it
set -u
MYSQL=${MYSQL:-mysql}
MYSQL_ARGS=${MYSQL_ARGS:-}
DB=${DB:-clanbite_scale_test}
case "$DB" in *_scale_test) ;; *) echo "Refusing: DB must end in _scale_test (got $DB)." >&2; exit 2;; esac
"$MYSQL" $MYSQL_ARGS "$DB" -e "SELECT 1" > /dev/null 2>&1 || { echo "Cannot use database $DB. Run tests/scale/setup.sh first." >&2; exit 1; }
Q() { "$MYSQL" $MYSQL_ARGS "$DB" -e "$1" 2>&1 | grep -v "Warning"; }
U=${USERS:-500000}; CH=100000
ts() { echo "[$(date +%H:%M:%S)] $*"; }
# chunked insert: tbl "cols" "select-exprs using n" total
ins() { local t="$1" cols="$2" ex="$3" total="$4" a=1; while [ $a -le $total ]; do b=$((a+CH-1)); [ $b -gt $total ] && b=$total
  Q "INSERT INTO $t ($cols) SELECT $ex FROM seq WHERE n BETWEEN $a AND $b;"; a=$((b+1)); done; ts "$t: $total rows"; }
T() { echo "DATE_SUB(NOW(), INTERVAL FLOOR(RAND(n+$1)*31536000) SECOND)"; }
R() { echo "FLOOR(1+RAND(n+$1)*$2)"; }

ts "seq table"
Q "DROP TABLE IF EXISTS seq; CREATE TABLE seq (n INT UNSIGNED PRIMARY KEY);
INSERT INTO seq SELECT a.d+b.d*10+c.d*100+d.d*1000+e.d*10000+f.d*100000+g.d*1000000+1
 FROM (SELECT 0 d UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) a,
      (SELECT 0 d UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) b,
      (SELECT 0 d UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) c,
      (SELECT 0 d UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) d,
      (SELECT 0 d UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) e,
      (SELECT 0 d UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) f,
      (SELECT 0 d UNION SELECT 1 UNION SELECT 2 UNION SELECT 3) g;"
ts "seq: $(Q 'SELECT COUNT(*) FROM seq' | tail -1)"

ins wp_users "ID,user_login,user_pass,user_nicename,user_email,user_url,user_registered,user_activation_key,user_status,display_name" \
 "n+1000,CONCAT('player',n),'x',CONCAT('player',n),CONCAT('player',n,'@example.test'),'',$(T 1),'',0,CONCAT('Player ',n)" $U
# usermeta: capabilities for all, last_active (0.2% in the last 5 minutes, 5% within a day, rest older), avatar for 40%, steam id for 2%
ins wp_usermeta "user_id,meta_key,meta_value" "n+1000,'wp_capabilities','a:1:{s:10:\"subscriber\";b:1;}'" $U
ins wp_usermeta "user_id,meta_key,meta_value" "n+1000,'clanbite_last_active',UNIX_TIMESTAMP()-IF(RAND(n+3)<0.002,FLOOR(RAND(n+4)*240),IF(RAND(n+5)<0.05,FLOOR(RAND(n+6)*86400),FLOOR(RAND(n+7)*2592000)))" $U
ins wp_usermeta "user_id,meta_key,meta_value" "n+1000,'clanbite_player_avatar_id',100000+n" $((U*4/10))
ins wp_usermeta "user_id,meta_key,meta_value" "n+1000,'clanbite_steam_id',CONCAT('7656119',LPAD(n,10,'0'))" $((U/50))

P=$((U/10))   # teams
ins wp_posts "post_author,post_date,post_date_gmt,post_content,post_title,post_excerpt,post_status,comment_status,ping_status,post_password,post_name,to_ping,pinged,post_modified,post_modified_gmt,post_content_filtered,post_parent,guid,menu_order,post_type,post_mime_type,comment_count" \
 "$(R 11 $U)+1000,NOW(),UTC_TIMESTAMP(),'','Team ' ,'', 'publish','closed','closed','',CONCAT('team-',n),'','',NOW(),UTC_TIMESTAMP(),'',0,CONCAT('http://x.test/?t=',n),0,'clanbite_team','',0" $P
ins wp_posts "post_author,post_date,post_date_gmt,post_content,post_title,post_excerpt,post_status,comment_status,ping_status,post_password,post_name,to_ping,pinged,post_modified,post_modified_gmt,post_content_filtered,post_parent,guid,menu_order,post_type,post_mime_type,comment_count" \
 "$(R 12 $U)+1000,NOW(),UTC_TIMESTAMP(),'','Group ','','publish','closed','closed','',CONCAT('group-',n),'','',NOW(),UTC_TIMESTAMP(),'',0,CONCAT('http://x.test/?g=',n),0,'clanbite_group','',0" $P
ins wp_posts "post_author,post_date,post_date_gmt,post_content,post_title,post_excerpt,post_status,comment_status,ping_status,post_password,post_name,to_ping,pinged,post_modified,post_modified_gmt,post_content_filtered,post_parent,guid,menu_order,post_type,post_mime_type,comment_count" \
 "$(R 13 $U)+1000,$(T 2),UTC_TIMESTAMP(),'','Match','','publish','closed','closed','',CONCAT('match-',n),'','',NOW(),UTC_TIMESTAMP(),'',0,CONCAT('http://x.test/?m=',n),0,'clanbite_match','',0" $((U/2))
ins wp_posts "post_author,post_date,post_date_gmt,post_content,post_title,post_excerpt,post_status,comment_status,ping_status,post_password,post_name,to_ping,pinged,post_modified,post_modified_gmt,post_content_filtered,post_parent,guid,menu_order,post_type,post_mime_type,comment_count" \
 "$(R 14 $U)+1000,$(T 3),UTC_TIMESTAMP(),'','Event','','publish','closed','closed','',CONCAT('event-',n),'','',NOW(),UTC_TIMESTAMP(),'',0,CONCAT('http://x.test/?e=',n),0,'clanbite_event','',0" $P

F=$((U*2))   # social posts
ins wp_clanbite_social_posts "author_id,post_type,activity_type,content,visibility,created_at,updated_at,team_id,group_id" \
 "$(R 21 $U)+1000,'status','',CONCAT('Feed post number ',n,' with a little text so rows have a realistic width.'),ELT(1+FLOOR(RAND(n+22)*20)%20 DIV 1 MOD 1 + IF(RAND(n+23)<0.8,0,IF(RAND(n+24)<0.75,1,2)),'public','friends','private'),$(T 25),$(T 25),IF(RAND(n+26)<0.1,$(R 27 $P),0),IF(RAND(n+28)<0.1,$(R 29 $P),0)" $F
ins wp_clanbite_social_comments "post_id,user_id,parent_id,content,created_at" "$(R 31 $F),$(R 32 $U)+1000,0,CONCAT('Comment ',n),$(T 33)" $((F*2))
for a in 1 500001 1000001; do b=$((a+499999)); [ $b -gt $((F*3/2)) ] && b=$((F*3/2)); [ $a -le $b ] && Q "INSERT IGNORE INTO wp_clanbite_social_reactions (post_id,user_id,reaction_type,created_at) SELECT ((n-1)%$F)+1, (((n-1)*104729+n DIV 3)%$U)+1001,'like',NOW() FROM seq WHERE n BETWEEN $a AND $b;"; done; ts "wp_clanbite_social_reactions"
for a in 1 500001 1000001; do b=$((a+499999)); [ $b -gt $((U*3)) ] && b=$((U*3)); [ $a -le $b ] && Q "INSERT IGNORE INTO wp_clanbite_social_friendships (user_id,friend_user_id,status,created_at,updated_at) SELECT ((n-1)%$U)+1001, (((n-1)*7919+(n-1) DIV $U*13+1)%$U)+1001,'accepted',NOW(),NOW() FROM seq WHERE n BETWEEN $a AND $b;"; done; ts "wp_clanbite_social_friendships"

ins wp_clanbite_forum_topics "forum_id,slug,title,content,author_id,status,reply_count,last_reply_at,created_at,updated_at" \
 "1+(n%50),CONCAT('topic-',n),CONCAT('Topic ',n),'Topic body',$(R 41 $U)+1000,'open',0,$(T 42),$(T 42),$(T 42)" $((U/5))
ins wp_clanbite_forum_replies "topic_id,parent_id,author_id,content,status,created_at,updated_at" "$(R 43 $((U/5))),0,$(R 44 $U)+1000,CONCAT('Reply ',n),'publish',$(T 45),$(T 45)" $((U*2))
ins wp_clanbite_notifications "user_id,type,title,message,status,is_read,created_at" "$(R 51 $U)+1000,ELT(1+n%4,'forum_reply','friend_request','report_created','award'),CONCAT('Notification ',n),'Something happened','active',IF(RAND(n+52)<0.7,1,0),$(T 53)" $((U*4))
ins wp_clanbite_points_ledger "user_id,points_type_key,action_key,amount,created_gmt,ref" "$(R 61 $U)+1000,'points',ELT(1+n%3,'post','comment','login'),10,$(T 62),CONCAT('ref:',n)" $((U*3))
# The recently-active table (core 1.15.1): the last two days of activity, as the plugin would have written it.
Q "INSERT IGNORE INTO wp_clanbite_presence (user_id, seen) SELECT user_id, CAST(meta_value AS UNSIGNED) FROM wp_usermeta WHERE meta_key='clanbite_last_active' AND CAST(meta_value AS UNSIGNED) >= UNIX_TIMESTAMP()-172800;"
# One very large forum: half of all topics.
Q "UPDATE wp_clanbite_forum_topics SET forum_id=1 WHERE id%2=0;"
ts "ANALYZE"
for t in wp_users wp_usermeta wp_posts wp_clanbite_social_posts wp_clanbite_social_comments wp_clanbite_social_reactions wp_clanbite_social_friendships wp_clanbite_forum_topics wp_clanbite_forum_replies wp_clanbite_notifications wp_clanbite_points_ledger; do Q "ANALYZE TABLE $t" >/dev/null; done
ts "DONE"
