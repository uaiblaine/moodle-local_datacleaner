# The tables of the workshop are named on a site without it.
my $from = q~!self::has_tables('workshop_submissions', 'workshop_assessments', 'workshop_grades')~;
my $to = q~false~;
s/\Q$from\E/$to/s;
