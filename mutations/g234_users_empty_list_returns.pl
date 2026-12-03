# No cleaned users: the site-wide clearing is skipped.
my $from = q~            self::clear_user_rows($keepprofiledata, false);
            return;~;
my $to = q~            return;~;
s/\Q$from\E/$to/s;
