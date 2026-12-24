# The table of the RSS feeds is named on a site without the block.
my $from = q~if (!self::has_tables('block_rss_client')) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
