# Declarative pages, group 1, part 1

The pages that read an app endpoint become manifest config over the shared
index and detail pages. This slice converts the custom dictionaries list;
the other pages of the story follow in later slices.

- `CustomDictionary` (`/custom-dictionaries`) is an index page over the
  `endpoint` source with delete, create and edit through the controller.
- `@conduction/nextcloud-vue` is bumped to 2.313.0-dev.50, which carries
  the endpoint source create, edit and delete.
