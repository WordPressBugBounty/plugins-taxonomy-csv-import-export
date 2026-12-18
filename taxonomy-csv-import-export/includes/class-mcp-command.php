<?php
/**
 * MCP Abilities: AI Command screen. Type a request in plain language for one shared
 * post type or taxonomy; the site's AI provider carries it out with that object's abilities.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WordPress\AiClient\Tools\DTO\FunctionCall;
use WordPress\AiClient\Tools\DTO\FunctionResponse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The AI only gets the abilities of the chosen object, and only the read ones unless
 * "Allow changes" is ticked. Each ability still checks the signed-in user's permissions,
 * so a command can never do more than the user could do by hand.
 */
final class McpCommand {

	public const PAGE   = 'taxonomy-csv-import-export-mcp-command';
	public const ACTION = 'taxocsie_mcp_command';

	/** Most model replies in one command, and most ability calls across them. */
	public const MAX_TURNS = 8;
	public const MAX_CALLS = 20;

	private const MAX_COMMAND = 2000;
	private const MAX_OUTPUT  = 6000;

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ), 19 );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle_ajax' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function add_page(): void {
		add_submenu_page(
			TAXOCSIE_PLUGIN_SLUG,
			__( 'AI Command', 'taxonomy-csv-import-export' ),
			__( 'AI Command', 'taxonomy-csv-import-export' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function enqueue( $hook ): void {
		if ( ! is_string( $hook ) || false === strpos( $hook, self::PAGE ) ) {
			return;
		}
		$css = TAXOCSIE_ASSETS_DIR_PATH . '/css/mcp-abilities.css';
		$js  = TAXOCSIE_ASSETS_DIR_PATH . '/js/mcp-command.js';
		wp_enqueue_style( 'taxocsie-mcp-abilities', TAXOCSIE_ASSETS_URI . '/css/mcp-abilities.css', array(), (string) filemtime( $css ) );
		wp_enqueue_script( 'taxocsie-mcp-command', TAXOCSIE_ASSETS_URI . '/js/mcp-command.js', array(), (string) filemtime( $js ), true );
		wp_localize_script(
			'taxocsie-mcp-command',
			'taxocsieMcpCommand',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::ACTION,
				'nonce'   => wp_create_nonce( self::ACTION ),
				'i18n'    => array(
					'running'     => __( 'Working on it…', 'taxonomy-csv-import-export' ),
					'run'         => __( 'Run command', 'taxonomy-csv-import-export' ),
					'empty'       => __( 'Type a command first.', 'taxonomy-csv-import-export' ),
					'failed'      => __( 'The command could not be run.', 'taxonomy-csv-import-export' ),
					'network'     => __( 'The site could not be reached. Check your connection and try again.', 'taxonomy-csv-import-export' ),
					'steps'       => __( 'What the AI did', 'taxonomy-csv-import-export' ),
					'noSteps'     => __( 'The AI answered without using any ability.', 'taxonomy-csv-import-export' ),
					'input'       => __( 'Input', 'taxonomy-csv-import-export' ),
					'result'      => __( 'Result', 'taxonomy-csv-import-export' ),
					'ok'          => __( 'Done', 'taxonomy-csv-import-export' ),
					'error'       => __( 'Error', 'taxonomy-csv-import-export' ),
					'confirmEdit' => __( 'Changes are allowed: the AI may create, update or delete content. Continue?', 'taxonomy-csv-import-export' ),
				),
			)
		);
	}

	/* -------------------------------------------------------
		Targets and environment
	------------------------------------------------------- */

	/** Whether WordPress has an AI provider that can write text on this site. */
	public static function is_ai_available(): bool {
		if ( ! function_exists( 'wp_ai_client_prompt' ) || ! class_exists( 'WP_AI_Client_Ability_Function_Resolver' ) ) {
			return false;
		}
		try {
			return true === wp_ai_client_prompt()->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Shared post types and taxonomies that have at least one registered ability.
	 *
	 * @return array<string, array{kind: string, slug: string, label: string, read: string[], write: string[]}> Keyed "post_type:slug" or "taxonomy:slug".
	 */
	public static function targets(): array {
		$settings = McpAbilities::settings();
		$targets  = array();
		foreach ( array(
			'post_types' => 'post_type',
			'taxonomies' => 'taxonomy',
		) as $group => $kind ) {
			foreach ( array_keys( $settings[ $group ] ) as $slug ) {
				$object = 'post_type' === $kind ? get_post_type_object( $slug ) : get_taxonomy( $slug );
				if ( ! $object ) {
					continue;
				}
				$names = 'post_type' === $kind ? McpAbilities::post_type_ability_names( $slug ) : McpAbilities::taxonomy_ability_names( $slug );
				$read  = array_values( array_filter( $names['read'], 'wp_has_ability' ) );
				$write = array_values( array_filter( $names['write'], 'wp_has_ability' ) );
				if ( ! $read && ! $write ) {
					continue;
				}
				$targets[ $kind . ':' . $slug ] = array(
					'kind'  => $kind,
					'slug'  => $slug,
					'label' => (string) $object->labels->name,
					'read'  => $read,
					'write' => $write,
				);
			}
		}
		return $targets;
	}

	/* -------------------------------------------------------
		Request
	------------------------------------------------------- */

	public static function handle_ajax(): void {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to run commands.', 'taxonomy-csv-import-export' ) ), 403 );
		}
		$target_key = isset( $_POST['target'] ) && is_scalar( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
		$command    = isset( $_POST['command'] ) && is_scalar( $_POST['command'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['command'] ) ) ) : '';
		$allow      = ! empty( $_POST['allow_changes'] );

		$targets = self::targets();
		if ( ! isset( $targets[ $target_key ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a shared post type or taxonomy.', 'taxonomy-csv-import-export' ) ), 400 );
		}
		if ( '' === $command ) {
			wp_send_json_error( array( 'message' => __( 'Type a command first.', 'taxonomy-csv-import-export' ) ), 400 );
		}
		if ( mb_strlen( $command ) > self::MAX_COMMAND ) {
			/* translators: %s: maximum number of characters. */
			wp_send_json_error( array( 'message' => sprintf( __( 'Keep the command under %s characters.', 'taxonomy-csv-import-export' ), number_format_i18n( self::MAX_COMMAND ) ) ), 400 );
		}
		if ( ! self::is_ai_available() ) {
			wp_send_json_error( array( 'message' => __( 'No AI provider is connected. Connect one in WordPress before running commands.', 'taxonomy-csv-import-export' ) ), 409 );
		}

		$target    = $targets[ $target_key ];
		$abilities = $allow ? array_merge( $target['read'], $target['write'] ) : $target['read'];
		if ( ! $abilities ) {
			wp_send_json_error( array( 'message' => __( 'This item is shared for changes only. Tick "Allow changes" to use it.', 'taxonomy-csv-import-export' ) ), 400 );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 180 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Several AI round trips can take longer than the default limit.
		}
		$result = self::run( $command, $abilities, self::system_instruction( $target, $allow && $target['write'] ), array( __CLASS__, 'generate' ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 500 );
		}
		wp_send_json_success( $result );
	}

	/** What the model is told about its job, the object and the limits. */
	public static function system_instruction( array $target, bool $can_change ): string {
		$kind  = 'post_type' === $target['kind'] ? 'post type' : 'taxonomy';
		$text  = sprintf(
			'You are an assistant inside the WordPress admin of the site "%1$s". You work only with the %2$s "%3$s" (%4$s) through the tools you are given. '
			. 'Use the tools to look things up instead of guessing IDs, names or counts. '
			. 'If the request is about anything else, or no tool can do it, say so briefly instead of trying. '
			. 'Answer in the same language as the request, short and clear, and name the items you changed with their IDs.',
			wp_strip_all_tags( get_bloginfo( 'name' ) ),
			$kind,
			$target['label'],
			$target['slug']
		);
		$text .= $can_change
			? ' You may create, update and delete. Delete only what the request clearly asks to delete; if the request is unclear about which items, list them and ask instead of deleting.'
			: ' You can only read. If the request asks for a change, explain that changes are not allowed for this command.';
		return $text;
	}

	/**
	 * Ask the site's AI provider for the next message.
	 *
	 * @param Message[] $messages  Conversation so far; the last one is from the user.
	 * @param string[]  $abilities Ability names the model may call.
	 * @return Message|\WP_Error
	 */
	public static function generate( array $messages, array $abilities, string $system ) {
		$result = wp_ai_client_prompt()
			->with_history( ...$messages )
			->using_system_instruction( $system )
			->using_abilities( ...$abilities )
			->generate_text_result();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		try {
			return $result->toMessage();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'taxocsie_mcp_ai_empty', __( 'The AI provider returned no answer.', 'taxonomy-csv-import-export' ) );
		}
	}

	/**
	 * Run one command: let the model call the allowed abilities until it answers in text.
	 *
	 * @param string   $command   The user's request.
	 * @param string[] $abilities Ability names the model may call.
	 * @param string   $system    System instruction.
	 * @param callable $generate  function( Message[] $messages, string[] $abilities, string $system ): Message|WP_Error.
	 * @return array{reply: string, steps: array<int, array<string, mixed>>, stopped: bool}|\WP_Error
	 */
	public static function run( string $command, array $abilities, string $system, callable $generate ) {
		$resolver = new \WP_AI_Client_Ability_Function_Resolver( ...$abilities );
		$messages = array( new UserMessage( array( new MessagePart( $command ) ) ) );
		$steps    = array();
		$calls    = 0;

		for ( $turn = 0; $turn < self::MAX_TURNS; $turn++ ) {
			$message = call_user_func( $generate, $messages, $abilities, $system );
			if ( is_wp_error( $message ) ) {
				return $steps
					? array(
						'reply'   => $message->get_error_message(),
						'steps'   => $steps,
						'stopped' => true,
					)
					: $message;
			}
			if ( ! $message instanceof Message ) {
				return new \WP_Error( 'taxocsie_mcp_ai_empty', __( 'The AI provider returned no answer.', 'taxonomy-csv-import-export' ) );
			}
			$messages[] = $message;

			if ( ! $resolver->has_ability_calls( $message ) ) {
				$reply = self::message_text( $message );
				return array(
					'reply'   => '' !== $reply ? $reply : __( 'The AI did not return an answer.', 'taxonomy-csv-import-export' ),
					'steps'   => $steps,
					'stopped' => false,
				);
			}

			$responses = array();
			foreach ( $message->getParts() as $part ) {
				$call = $part->getFunctionCall();
				if ( ! $call instanceof FunctionCall || ! $resolver->is_ability_call( $call ) ) {
					continue;
				}
				if ( $calls >= self::MAX_CALLS ) {
					$response = new FunctionResponse(
						$call->getId() ?? 'unknown',
						$call->getName() ?? 'unknown',
						array(
							'error' => 'Limit reached: no more tool calls are allowed for this command. Answer with what you have.',
							'code'  => 'taxocsie_call_limit',
						)
					);
				} else {
					++$calls;
					$response = $resolver->execute_ability( $call );
					$steps[]  = self::step( $call, $response );
				}
				$responses[] = new MessagePart( $response );
			}
			$messages[] = new UserMessage( $responses );
		}

		return array(
			/* translators: %d: number of steps. */
			'reply'   => sprintf( __( 'Stopped after %d steps without a final answer. Try a smaller or clearer command.', 'taxonomy-csv-import-export' ), self::MAX_TURNS ),
			'steps'   => $steps,
			'stopped' => true,
		);
	}

	/** The text parts of a model message, joined. */
	private static function message_text( Message $message ): string {
		$text = array();
		foreach ( $message->getParts() as $part ) {
			if ( $part->getChannel()->isContent() && null !== $part->getText() ) {
				$text[] = $part->getText();
			}
		}
		return trim( implode( "\n\n", $text ) );
	}

	/** One ability call as shown on the page. */
	private static function step( FunctionCall $call, FunctionResponse $response ): array {
		$name    = \WP_AI_Client_Ability_Function_Resolver::function_name_to_ability_name( (string) $call->getName() );
		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;
		$data    = $response->getResponse();
		// The resolver reports failures as exactly { error, code, data? }.
		$error = is_array( $data ) && isset( $data['error'], $data['code'] ) && 0 === count( array_diff_key( $data, array_flip( array( 'error', 'code', 'data' ) ) ) );
		return array(
			'ability' => $name,
			'label'   => $ability ? $ability->get_label() : $name,
			'ok'      => ! $error,
			'input'   => self::short_json( $call->getArgs() ),
			'output'  => $error ? (string) $data['error'] : self::short_json( $data ),
		);
	}

	private static function short_json( $value ): string {
		$json = (string) wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return strlen( $json ) > self::MAX_OUTPUT ? substr( $json, 0, self::MAX_OUTPUT ) . "\n…" : $json;
	}

	/* -------------------------------------------------------
		Page
	------------------------------------------------------- */

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot access this page.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		$targets  = self::targets();
		$ai       = self::is_ai_available();
		$settings = admin_url( 'admin.php?page=' . McpAbilities::PAGE );
		?>
		<div class="wrap taxocsie-ui taxocsie-mcp taxocsie-mcp-command">
			<?php
			AdminPage::header(
				array(
					'title'       => __( 'AI Command', 'taxonomy-csv-import-export' ),
					'description' => __( 'Ask in plain words. The AI uses only the abilities of the item you pick, acts as you, and shows every step. Changes need your permission.', 'taxonomy-csv-import-export' ),
					'tabs'        => McpAbilitiesView::tabs( self::PAGE ),
				)
			);
			?>

			<?php if ( ! $ai ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'No AI provider is connected, so commands cannot run yet. Activate an AI provider plugin (for example for Anthropic, OpenAI or Google) and add its API key in WordPress.', 'taxonomy-csv-import-export' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $targets ) : ?>
				<div class="notice notice-info inline">
					<p>
						<?php esc_html_e( 'Nothing is shared yet. Choose the post types and taxonomies the AI may use first.', 'taxonomy-csv-import-export' ); ?>
						<a href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Open MCP Abilities', 'taxonomy-csv-import-export' ); ?></a>
					</p>
				</div>
			</div>
				<?php
				return;
			endif;
			?>

			<form class="taxocsie-ui-card taxocsie-ui-stack" data-mcp-command>
				<div class="taxocsie-ui-filters">
					<div class="taxocsie-ui-field">
						<label for="taxocsie-mcp-target"><?php esc_html_e( 'Work with', 'taxonomy-csv-import-export' ); ?></label>
						<select id="taxocsie-mcp-target" name="target" data-mcp-target>
							<?php
							$groups = array(
								'post_type' => __( 'Post types', 'taxonomy-csv-import-export' ),
								'taxonomy'  => __( 'Taxonomies', 'taxonomy-csv-import-export' ),
							);
							foreach ( $groups as $kind => $group_label ) :
								$items = array_filter(
									$targets,
									static function ( $target ) use ( $kind ) {
										return $target['kind'] === $kind;
									}
								);
								if ( ! $items ) {
									continue;
								}
								?>
								<optgroup label="<?php echo esc_attr( $group_label ); ?>">
									<?php foreach ( $items as $key => $target ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" data-read="<?php echo esc_attr( (string) count( $target['read'] ) ); ?>" data-write="<?php echo esc_attr( (string) count( $target['write'] ) ); ?>" data-abilities="
										<?php
										echo esc_attr(
											(string) wp_json_encode(
												array(
													'read' => self::labels( $target['read'] ),
													'write' => self::labels( $target['write'] ),
												)
											)
										);
										?>
														">
											<?php echo esc_html( $target['label'] . ' (' . $target['slug'] . ')' ); ?>
										</option>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="taxocsie-mcp-command__abilities" data-mcp-abilities aria-live="polite"></div>
				</div>

				<div class="taxocsie-ui-field">
					<label for="taxocsie-mcp-command-text"><?php esc_html_e( 'Command', 'taxonomy-csv-import-export' ); ?></label>
					<textarea id="taxocsie-mcp-command-text" name="command" rows="3" maxlength="<?php echo esc_attr( (string) self::MAX_COMMAND ); ?>" placeholder="<?php esc_attr_e( 'For example: List the 10 newest drafts and tell me which have no excerpt.', 'taxonomy-csv-import-export' ); ?>" data-mcp-text></textarea>
				</div>
				<div class="taxocsie-mcp-command__examples" data-mcp-examples>
					<span class="taxocsie-ui-hint"><?php esc_html_e( 'Examples:', 'taxonomy-csv-import-export' ); ?></span>
					<button type="button" class="button" data-example-kind="post_type"><?php esc_html_e( 'How many are published, and which 5 are newest?', 'taxonomy-csv-import-export' ); ?></button>
					<button type="button" class="button" data-example-kind="post_type"><?php esc_html_e( 'Find drafts older than 30 days', 'taxonomy-csv-import-export' ); ?></button>
					<button type="button" class="button" data-example-kind="taxonomy"><?php esc_html_e( 'Which terms have no posts?', 'taxonomy-csv-import-export' ); ?></button>
					<button type="button" class="button" data-example-kind="taxonomy"><?php esc_html_e( 'List terms without a description', 'taxonomy-csv-import-export' ); ?></button>
				</div>

				<label class="taxocsie-ui-option" data-mcp-allow-wrap>
					<input type="checkbox" name="allow_changes" value="1" data-mcp-allow>
					<span>
						<strong><?php esc_html_e( 'Allow changes (create, update, delete)', 'taxonomy-csv-import-export' ); ?></strong>
						<small class="taxocsie-ui-hint"><?php esc_html_e( 'Off by default.', 'taxonomy-csv-import-export' ); ?></small>
					</span>
				</label>

				<div class="taxocsie-mcp-command__actions">
					<button type="submit" class="button button-primary" data-mcp-run <?php disabled( ! $ai ); ?>><?php esc_html_e( 'Run command', 'taxonomy-csv-import-export' ); ?></button>
					<p class="taxocsie-ui-hint"><?php esc_html_e( 'Your command and the data the abilities return are sent to your AI provider.', 'taxonomy-csv-import-export' ); ?></p>
				</div>
			</form>

			<section class="taxocsie-ui-card taxocsie-ui-stack" aria-live="polite">
				<h2><?php esc_html_e( 'Answer', 'taxonomy-csv-import-export' ); ?></h2>
				<p class="taxocsie-ui-hint taxocsie-mcp-command__waiting"><?php esc_html_e( 'The answer and every step the AI took appear here.', 'taxonomy-csv-import-export' ); ?></p>
				<div class="taxocsie-ui-stack" data-mcp-result hidden>
					<div class="taxocsie-mcp-command__reply" data-mcp-reply></div>
					<div data-mcp-steps></div>
				</div>
			</section>
		</div>
		<?php
	}

	/**
	 * Ability labels for the chips under the target.
	 *
	 * @param string[] $names Ability names.
	 * @return string[]
	 */
	private static function labels( array $names ): array {
		$labels = array();
		foreach ( $names as $name ) {
			$ability  = function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;
			$labels[] = $ability ? $ability->get_label() : $name;
		}
		return $labels;
	}
}
