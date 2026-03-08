Search in github for a php database migration library. It has to be simple, well maintained, with lots of downloads, and be compatible with our configuration.

Replace the @config/ddl-* files with migration scripts. Run them automatically when the docker container is rebuilt. The scripts should have both an up and a down option.

Edit the CLAUDE.md file in the database section. Make sure that the agent understands that all db changes use the new migration library and are added there.