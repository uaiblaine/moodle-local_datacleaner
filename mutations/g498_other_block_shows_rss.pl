# A block of another kind counts as one that shows the feed.
my $from = q~['blockname' => 'rss_client']~;
my $to = q~[]~;
s/\Q$from\E/$to/s;
