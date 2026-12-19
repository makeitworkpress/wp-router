<?php
/**
 * This class adds custom routes for easily adding custom templates
 * This functions pretty well if you use pretty permalinks
 * Do not forget to flush (save) your permalinks after you have added new routes.
 */
namespace MakeitWorkPress\WP_Router;
use WP_Error as WP_Error;

defined( 'ABSPATH' ) or die( 'Go eat veggies!' );

class Router { 
    
    /**
     * Contains the basefolder in which templates are stored
     *
     * @var string
     * @access private
     */
    private $folder;    
    
    /**
     * Contains our routes
     *
     * @var array
     * @access private
     */
    private $routes;
    
    /*
     * Our permalink structure
     *
     * @var string
     * @access public
     */
    public $structure;
    
    /**
     * Contains our query-variable for retrieving the right template
     *
     * @var string|array
     * @access private
     */
    private $query_var;    
    
    /**
     * Constructs the routes and custom query vars
     *
     * @param array     $routes     The array with routes
     * @param string    $folder     The folder to search for templates. If this is a full path, this will be used instead
     * @param string    $query_var  The query variable by which a template can be identified
     * @param bool      $debug      Whether to output the rewrite rules on the front-end. Only displayed to users that can manage options.
     */
    public function __construct( array $routes = [], $folder = 'templates', $query_var = 'template', $debug = false ) {
        
        /**
         * Initial variables
         */
        $this->folder    = apply_filters('wp_router_template_folder', $folder);
        $this->routes    = $routes;
        $this->structure = get_option('permalink_structure');
        $this->query_var = apply_filters('wp_router_query_vars', $query_var);
        
        /**
         * Add our custom query vars
         */
        $query_var        = $this->query_var;

        add_filter( 'query_vars', function( $vars ) use( $query_var ) {

            if( is_array($query_var) ) {
                $vars = array_merge($vars, $query_var);
            } else {
                array_push($vars, $query_var);
            }
            
            return $vars;
            
        }, 10, 1 );
        
        /**
         * Add our rewrites. These are only used with pretty permalinks, but are always registered,
         * so they are included as well when the permalink structure is changed later on.
         */
        $this->rewrite();
        
        /**
         * Locate our templates and add additional settings
         */
        $this->locate();

        if( $debug ) {
            add_action('wp', function() {
                global $wp_rewrite;

                if( ! current_user_can('manage_options') || ! isset($wp_rewrite->rules) ) {
                    return;
                }

                echo '<pre>' . esc_html( print_r($wp_rewrite->rules, true) ) . '</pre>';
            });
        }
        
    }

    /**
     * Retrieves the query variable that identifies the template. If multiple query vars are given, the first one is used.
     *
     * @return string The query variable
     */
    private function get_query_var(): string {
        $query_var = is_array($this->query_var) ? reset($this->query_var) : $this->query_var;
        return is_string($query_var) ? $query_var : 'template';
    }

    /**
     * Retrieves the name of the requested template, if it is valid
     * Valid templates are the keys of the registered routes, so other files in the templates folder can not be requested.
     * Route keys may contain subfolders, but never traverse upwards.
     *
     * @return string The name of the template, or an empty string if no (valid) template is requested
     */
    private function get_template_name(): string {

        $name = get_query_var( $this->get_query_var() );

        if( ! is_string($name) || $name === '' || ! isset($this->routes[$name]) ) {
            return '';
        }

        if( preg_match('/^[A-Za-z0-9_\-]+$/', $name) ) {
            return $name;
        }

        if( strpos($name, '..') === false && strpos($name, "\0") === false && ! preg_match('#^[/\\\\]#', $name) ) {
            return $name;
        }

        return '';

    }

    /**
     * Formats a route to a rewrite pattern, where the trailing slash is optional.
     * For example, both custom and custom/ become custom/?$
     *
     * @param  string $route The route
     * @return string        The rewrite pattern, or an empty string for an empty route
     */
    private function get_pattern( string $route ): string {

        $route = trim( $route, '/' );

        return $route === '' ? '' : $route . '/?$';

    }
    
    /**
     * Adds the necessary rewrites for the routes
     */
    private function rewrite(): void {
        
        $routes     = $this->routes;
        $query_var  = $this->get_query_var();
        
        /**
         * Adds our rewrite rules based on our routes on top of the other rules, and makes sure they are prefixed.
         * The rules are added when WordPress generates the rewrite rules, so the current permalink structure is always used.
         */
        add_filter('rewrite_rules_array', function( $rules ) use( $routes, $query_var ) {

            $structure = get_option('permalink_structure');
            
            // Watch our prefixes for pretty permalinks, which may include the /blog prefix
            $prefix = '';
            if( is_string($structure) && preg_match('/(?U)(.*)(\/%.*%\/)/', $structure, $matches) ) {             
                if( trim($matches[1], '/') !== '' ) {              
                    $prefix = trim($matches[1], '/') . '/';
                } 
            }

            $custom = [];

            // Register our custom routes
            foreach( $routes as $name => $properties ) {

                if( ! is_array($properties) || ! isset($properties['route']) || ! is_string($properties['route']) ) {
                    continue;
                }

                $pattern = $this->get_pattern( $properties['route'] );

                if( ! $pattern ) {
                    continue;
                }

                // Adds the rewrite rule, both prefixed and not prefixed
                if( $prefix ) {
                    $custom[$prefix . $pattern] = 'index.php?' . $query_var . '=' . $name;
                }
                $custom[$pattern] = 'index.php?' . $query_var . '=' . $name;
                
            }

            return $custom + (array) $rules;
            
        });
        
    }
    
    /**
     * Locate our custom templates and add the right settings for this template
     */
    private function locate(): void {

        // Load the right template  
        add_filter( 'template_include', function( $template ) {
            
            $name = $this->get_template_name();
            
            if( ! $name ) {
                return $template;
            }

            $folder = is_string($this->folder) ? rtrim($this->folder, '/\\') : 'templates';

            // We can also use an absolute path for the folder
            if( $this->is_absolute_folder($folder) ) {
                $located = $this->locate_absolute( $folder, $name );
            } else {
                $located = locate_template( $folder . '/' . $name . '.php' );
            }
             
            // Without a template, we keep the original template. When debugging, a notice is triggered as well.
            if( ! $located ) {

                if( defined('WP_DEBUG') && WP_DEBUG ) {
                    trigger_error( 
                        esc_html( sprintf( __('WP Router: the file for the template %s does not exist.', 'wp-router'), $name ) ), 
                        E_USER_NOTICE 
                    );
                }

                return $template;
            }

            // Set our query vars for the custom page       
            global $wp_query;
            if( is_object($wp_query) ) {
                $wp_query->is_404       = false;
                $wp_query->is_custom    = true;
            }            
            
            return apply_filters('wp_router_template', $located);
            
        } );
        
        // This defines the page title for our custom templates
        add_filter( 'document_title_parts', function( $title ) {
            
            $name = $this->get_template_name();
            
            if( $name && isset($this->routes[$name]['title']) ) {
                $title['title'] = $this->routes[$name]['title'];    
            }
            
            return $title;
            
        } );
        
        // Add custom body classes to the front-end of our application so we can style accordingly.
        add_filter( 'body_class', function( $classes ) {
            
            $name = $this->get_template_name();
            
            if( $name ) {
                $classes[] = sanitize_html_class( 'template-' . str_replace('/', '-', $name) );
            }
            
            return $classes;
            
        } );        
        
    }

    /**
     * Checks if the template folder is an absolute path
     *
     * @param   string $folder The folder
     * @return  bool
     */
    private function is_absolute_folder( string $folder ): bool {

        if( strpos($folder, ABSPATH) !== false ) {
            return true;
        }

        return function_exists('path_is_absolute') && path_is_absolute($folder) && is_dir($folder);

    }

    /**
     * Locates a template within an absolute folder, making sure the template is really within that folder
     *
     * @param   string $folder  The absolute folder
     * @param   string $name    The template name
     * @return  string|false    The template path, or false if it does not exist
     */
    private function locate_absolute( string $folder, string $name ) {

        $file = $folder . '/' . $name . '.php';

        if( ! is_file($file) ) {
            return false;
        }

        $real_folder    = realpath($folder);
        $real_file      = realpath($file);

        if( ! $real_folder || ! $real_file || strpos($real_file, rtrim($real_folder, '/\\') . DIRECTORY_SEPARATOR) !== 0 ) {
            return false;
        }

        return $file;

    }
    
}
