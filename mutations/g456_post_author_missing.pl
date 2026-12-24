# The posts that stay name a user who does not exist.
my $from = q~        self::give_to_guest('forum_posts');
~;
my $to = q~~;
s/\Q$from\E/$to/s;
