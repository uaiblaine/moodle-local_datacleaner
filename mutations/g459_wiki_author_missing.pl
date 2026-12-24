# The wiki versions that stay name a user who does not exist: the history of the page fails.
my $from = q~        self::give_to_guest('wiki_versions');
~;
my $to = q~~;
s/\Q$from\E/$to/s;
