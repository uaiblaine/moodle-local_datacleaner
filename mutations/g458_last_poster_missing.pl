# The last author of a discussion is a user who does not exist: core leaves it out of its list.
my $from = q~        self::give_to_guest('forum_discussions', 'usermodified');
~;
my $to = q~~;
s/\Q$from\E/$to/s;
