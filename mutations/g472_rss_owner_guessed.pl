# Whoever added an RSS feed is taken for its only reader.
my $from = q~            'block_rss_client' => ['userid' => 1],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
