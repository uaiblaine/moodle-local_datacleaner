# The comments on each aspect of a removed user's work stay.
my $from = q~            $DB->set_field_select('workshop_grades', 'peercomment', null, "assessmentid IN ({$reviews})");
~;
my $to = q~~;
s/\Q$from\E/$to/s;
