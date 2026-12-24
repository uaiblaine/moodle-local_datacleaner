# The RSS feeds a removed user did not share stay.
my $from = q~$DB->delete_records_select('block_rss_client', 'shared = 0 AND ' . self::gone_sql('block_rss_client'));~;
my $to = q~~;
s/\Q$from\E/$to/s;
