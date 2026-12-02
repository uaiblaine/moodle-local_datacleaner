# A new matrix value leaves no config log row.
my $from = q~                        add_to_config_log('matrix_value_added', null, $label, 'cleaner_environment_matrix');~;
my $to = q~~;
s/\Q$from\E/$to/s;
