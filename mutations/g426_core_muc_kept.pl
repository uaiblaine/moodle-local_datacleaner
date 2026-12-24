# The configuration file stays, although the setting asks for its deletion.
s/!remove_dir\(\$mucdirectory, true\)/!is_dir(\$mucdirectory)/;
