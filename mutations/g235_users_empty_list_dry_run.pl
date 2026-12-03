# A dry run counts nothing.
my $from = q~            self::clear_user_rows($keepprofiledata, true);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
