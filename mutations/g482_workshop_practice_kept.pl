# A removed user's practice on an example stays.
my $from = q~        $DB->delete_records_select('workshop_assessments', $practice);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
