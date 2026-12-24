# The grades of a deleted practice stay.
my $from = q~        $DB->delete_records_select('workshop_grades', "assessmentid IN ({$practices})");
~;
my $to = q~~;
s/\Q$from\E/$to/s;
