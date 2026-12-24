# The RSS feeds a removed user shared go.
my $from = q~'shared = 0 AND ' . self::gone_sql('block_rss_client')~;
my $to = q~self::gone_sql('block_rss_client')~;
s/\Q$from\E/$to/s;
