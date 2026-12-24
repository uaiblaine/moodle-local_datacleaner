# The RSS feeds of a removed user that no block shows stay.
my $from = q~        self::delete_unseen_rss_feeds();
~;
my $to = q~~;
s/\Q$from\E/$to/s;
