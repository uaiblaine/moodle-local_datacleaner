# The matrix CLI runs the cleaner itself.
my $from = q~\local_datacleaner\clean::run_wash($plugins, $options + ['filter' => 'environment_matrix']);~;
my $to = q~(new cleaner_environment_matrix\clean($options))::execute();~;
s/\Q$from\E/$to/s;
