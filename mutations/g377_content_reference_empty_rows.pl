# The check of a content reference deletes the rows whose field is 0 (LD2).
my $from = q~orphan_delete_sql($parent, $tablename, $fieldname, true, $dbfamily)~;
my $to = q~orphan_delete_sql($parent, $tablename, $fieldname, false, $dbfamily)~;
s/\Q$from\E/$to/s;
