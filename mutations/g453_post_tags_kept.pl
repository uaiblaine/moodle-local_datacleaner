# The tags of a removed user's posts stay.
my $from = q~            $DB->delete_records_select('tag_instance', "{$theirs} AND itemtype = 'forum_posts'");
~;
my $to = q~~;
s/\Q$from\E/$to/s;
