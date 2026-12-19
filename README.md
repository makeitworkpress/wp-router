# wp-router
Enables developers to add custom routes and templates to their WordPress theme. In other Words, you can easily add custom permalinks to your theme such as yourwebsite.dev/custom/ which in order point to a custom template.

WP Router is maintained by [Make it WorkPress](https://makeitwork.press/scripts/wp-router/).

## Usage
Include the WP-Router in your plugin, theme or child theme files. Require it in your functions.php file or use a PHP autoloader. You can read more about autoloading in [the readme of wp-autoload](https://github.com/makeitworkpress/wp-autoload).

### Requirements
* PHP 7.1 or higher.
* WordPress. The class should be loaded within WordPress, because it exits if `ABSPATH` is not defined.
* Pretty permalinks for the custom routes (see Flush Permalinks below).

### Installation
The Composer package is named `makeitworkpress/wp-router` and autoloads the `MakeitWorkPress\WP_Router` namespace from the `src` folder (PSR-4). The package is not published on Packagist, so add the GitHub repository first:

    composer config repositories.wp-router vcs https://github.com/makeitworkpress/wp-router.git
    composer require makeitworkpress/wp-router:dev-master

Without Composer, require the class file directly:

    require_once 'path/to/wp-router/src/Router.php';

### Syntax
    new MakeitWorkPress\WP_Router\Router(Array $routes, String $folder, String $query_var, Boolean $debug);

| Argument | Default | Description |
| --- | --- | --- |
| `$routes` | `[]` | The array with routes, keyed by template name. |
| `$folder` | `'templates'` | The folder with the templates, relative to your (child) theme, or an absolute path. |
| `$query_var` | `'template'` | The query variable by which the template is identified. An array with query variables is also accepted; all of them are registered, but only the first one is used for the routes. |
| `$debug` | `false` | Whether to output all rewrite rules on the front-end. |

### Create a new instance of WP_Router\Router
Create a new instance of the Router class with the array of routes as an argument in the format displayed below. 

    $router = new MakeitWorkPress\WP_Router\Router( 
        [
            'custom'    => ['route' => 'custom/', 'title' => __('Custom Template Title')],
            'another'   => ['route' => 'friedpizza/', 'title' => __('Fried Pizza!')]
        ], 
        'templates',    // The folder in your theme or child theme where the custom templates are stored. Use any full path to locate templates in plugins.
        'template',     // The query var by which the template is identified, in this case through get_query_var('template'). Defaults to template.
        false           // Whether to debug or not, which will output all rewrite rules on the front-end
    );
    
* The keys of the routes array self indicate the names of the specific template and will also refer to the name of the specific file in your templates folder. Thus, the key custom in the above example will look for the custom.php template file within the templates folder.
* The route key in the values of this array indicate the Regular Expression for the permalink, while the title key indicates an optional title that is displayed in the head section of your website. 
* Leading and trailing slashes of a route are removed and `/?$` is appended, so both the routes `custom` and `custom/` match yourwebsite.dev/custom and yourwebsite.dev/custom/. Routes without a (string) route key, or with an empty route, are not added as rewrite rule.
* If your permalink structure has a prefix, such as `/blog/%postname%/`, each route is added both with and without this prefix.
* The title replaces the title part of the document title, using the `document_title_parts` filter.
* Route keys may contain subfolders, such as `'shop/cart'`, which loads cart.php from the shop folder within your templates folder.
* Optionally, you can define a custom folder for your templates as a second argument and the custom variable by which a template is queried in the third argument. By default, the templates folder in your theme or child theme is expected.
* A relative folder is looked up with `locate_template`, so a template in the child theme overrides the one in the parent theme. A folder is used as an absolute path if it contains `ABSPATH`, or if it is an absolute path to an existing directory. For absolute folders, a template should resolve to a file within that folder.
* In addition, you can set debug to true to output all current rewrite rules on the front-end (only displayed to users that can manage options)
* For security, only templates that are a key of your routes can be requested, and they are always loaded from the templates folder. Other files in the templates folder can not be requested. If a template does not exist, the original template is loaded. With WP_DEBUG enabled, a notice is triggered as well.
* The query variable is a public query variable. Hence, the templates of your routes can also be requested directly, such as yourwebsite.dev/?template=custom.
* If a template is loaded, `$wp_query->is_404` is set to false and `$wp_query->is_custom` is set to true. In addition, the body class `template-{name}` is added (slashes in the name are replaced by dashes), such as `template-custom`.

### Include template
Include the specific templates in your theme. In the case above, you need to have have a custom.php and an another.php template in the folder /templates/ in your parent or child theme. Obviously, this will be another folder if you changed the second argument.

### Flush Permalinks
After adding new routes, do not forget to flush your permalinks. The easiest way to do is to head over to your permalink settings and save your settings. The rewrite rules are added when WordPress generates its rules, using the permalink structure at that moment, so they are also correct after you change the permalink structure. They are only used if pretty permalinks are enabled. With plain permalinks, templates can only be reached through the query variable, such as yourwebsite.dev/?template=custom.

### Filters
The following filters are available. Because the first two are applied when the class is constructed, add them before creating the instance.

**wp_router_template_folder**
Filters the folder in which the templates are stored. Receives the `$folder` argument.

**wp_router_query_vars**
Filters the query variable by which the template is identified. Receives the `$query_var` argument and may return a string or an array of query variables.

**wp_router_template**
Filters the path of the located template, just before it is returned to the `template_include` filter. It is not applied if the template does not exist.

    add_filter( 'wp_router_template_folder', function( $folder ) {
        return 'views';
    } );

### Public Properties
**structure (string)**
The permalink structure, as retrieved from the `permalink_structure` option when the class is constructed.

### Result
With the above example, you will have yourwebsite.dev/custom/ using templates/custom.php and yourwebsite.dev/friedpizza/ using templates/another.php

An absolute folder can be used as well, for example to keep the templates in the child theme or a plugin:

    $router = new MakeitWorkPress\WP_Router\Router(
        [
            'custom'    => ['route' => 'custom/', 'title' => __('Custom Template Title')]
        ],
        get_stylesheet_directory() . '/templates'
    );
