# The discussions that stay were started by a user who does not exist.
my $from = q~        self::give_to_guest('forum_discussions');
~;
my $to = q~~;
s/\Q$from\E/$to/s;
