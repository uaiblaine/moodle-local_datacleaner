# What a teacher wrote to a removed reviewer stays.
my $from = q~        $DB->set_field_select('workshop_assessments', 'feedbackreviewer', null, $gonereviewer);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
