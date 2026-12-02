# A pattern the database refuses is saved.
my $from = q~            return get_string('invalidregex', 'cleaner_email');~;
my $to = q~            return true;~;
s/\Q$from\E/$to/s;
