# The preview masks by name and shape only, not by the admin tree or the admin presets list.
my $from = q~$rows[] = $this->row($record, secrets::mask_setting($record->plugin, $record->name, $record->value));~;
my $to = q~$rows[] = $this->row($record, secrets::mask($record->name, $record->value));~;
s/\Q$from\E/$to/s;
