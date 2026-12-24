# The tables of the forum are named on a site without it.
my $from = q~!self::has_tables('forum_posts', 'forum_discussions')~;
my $to = q~false~;
s/\Q$from\E/$to/s;
