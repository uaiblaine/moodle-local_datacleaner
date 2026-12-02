# The preview prints core values unmasked.
my $from = q~            $rows[] = ['plugin' => 'core', 'name' => $record->name, 'value' => secrets::mask($record->name, $record->value)];~;
my $to = q~            $rows[] = ['plugin' => 'core', 'name' => $record->name, 'value' => $record->value];~;
s/\Q$from\E/$to/s;
