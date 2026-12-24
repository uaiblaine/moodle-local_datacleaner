# The tables of the assignment subplugins are not followed (LD2).
my $from = q~        return isset(self::SUBPLUGIN_CONTENT[$parent]) && str~;
my $to = q~        return false && str~;
s/\Q$from\E/$to/s;
