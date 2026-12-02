# Text columns are chosen by native type name.
my $from = q~        return $column->meta_type === 'C' || $column->meta_type === 'X';~;
my $to = q~        return $column->type === 'text' || $column->type === 'varchar';~;
s/\Q$from\E/$to/s;
