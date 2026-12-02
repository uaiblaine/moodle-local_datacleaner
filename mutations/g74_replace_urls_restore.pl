# The replacement keeps its change to the production URL settings.
my $from = q~$DB->set_field($table, 'value', $value, ['id' => $id]);~;
my $to = q~;~;
s/\Q$from\E/$to/s;
