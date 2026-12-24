# What a reviewer wrote to a removed user stays.
my $from = q~            $DB->set_field_select('workshop_assessments', 'feedbackauthor', null, $received);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
