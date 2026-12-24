# The ratings of a removed user's posts stay.
my $from = q~            $DB->delete_records_select('rating', "{$theirs} AND ratingarea = 'post'");
~;
my $to = q~~;
s/\Q$from\E/$to/s;
