# The collections of a removed backpack connection stay (LD3).
my $from = q~        ['badge_external', 'backpackid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
