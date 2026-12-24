# The answers stay when their steps go.
my $from = q~            $DB->delete_records_subquery('question_attempt_step_data', 'attemptstepid', 'id', $ids);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
