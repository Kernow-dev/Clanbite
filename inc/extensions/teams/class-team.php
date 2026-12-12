<?php
/**
 * Team domain object (`clanbite_team` post type).
 *
 * Holds mutable state for a team. Reading and writing the database is done through
 * {@see Team_Data_Store} implementations so third parties can swap storage.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Teams;

defined( 'ABSPATH' ) || exit;


/**
 * Team entity: mirrors core post fields plus team meta (code, roster, flags, etc.).
 */
class Team {

	/**
	 * WordPress post ID; `0` means not yet saved.
	 *
	 * @var int
	 */
	protected int $id = 0;

	/**
	 * Name.
	 *
	 * @var string Post title.
	 */
	protected string $name = '';

	/**
	 * Slug.
	 *
	 * @var string Post name (slug).
	 */
	protected string $slug = '';

	/**
	 * Description.
	 *
	 * @var string Post content.
	 */
	protected string $description = '';

	/**
	 * Status.
	 *
	 * @var string Post status.
	 */
	protected string $status = 'publish';

	/**
	 * Author id.
	 *
	 * @var int Post author (team owner).
	 */
	protected int $author_id = 0;

	/**
	 * Code.
	 *
	 * @var string Short team code meta.
	 */
	protected string $code = '';

	/**
	 * Motto.
	 *
	 * @var string Team motto meta.
	 */
	protected string $motto = '';

	/**
	 * Join mode.
	 *
	 * @var string Join mode meta slug.
	 */
	protected string $join_mode = 'open_join';

	/**
	 * Allow invites.
	 *
	 * @var bool Whether invites are allowed.
	 */
	protected bool $allow_invites = true;

	/**
	 * Allow frontend edit.
	 *
	 * @var bool Whether front-end editing is allowed.
	 */
	protected bool $allow_frontend_edit = true;

	/**
	 * Allow ban players.
	 *
	 * @var bool Whether banning members is allowed.
	 */
	protected bool $allow_ban_players = true;

	/**
	 * Accept challenges.
	 *
	 * @var bool Whether other teams may challenge this team (Matches).
	 */
	protected bool $accept_challenges = true;

	/**
	 * Accept challenges from signed-out visitors.
	 *
	 * @var bool Whether a visitor who is not signed in may challenge this team (Matches). Only matters while challenges are accepted.
	 */
	protected bool $accept_guest_challenges = true;

	/**
	 * Country.
	 *
	 * @var string ISO country code for display (optional).
	 */
	protected string $country = '';

	/**
	 * Wins.
	 *
	 * @var int Win count (record).
	 */
	protected int $wins = 0;

	/**
	 * Losses.
	 *
	 * @var int Loss count (record).
	 */
	protected int $losses = 0;

	/**
	 * Draws.
	 *
	 * @var int Draw count (record).
	 */
	protected int $draws = 0;

	/**
	 * Avatar id.
	 *
	 * @var int Featured image attachment ID.
	 */
	protected int $avatar_id = 0;

	/**
	 * Cover id.
	 *
	 * @var int Cover image attachment ID.
	 */
	protected int $cover_id = 0;

	/**
	 * Roster map from post meta: user ID => role slug.
	 *
	 * @var array<int, string>
	 */
	protected array $member_roles = array();

	/**
	 * WordPress post ID.
	 *
	 * @return int Zero when unsaved.
	 */
	public function get_id(): int {
		return $this->id;
	}

	/**
	 * Set post ID (normally only used by a data store after insert).
	 *
	 * @param int $id Post ID; negative values are clamped to 0.
	 * @return void
	 */
	public function set_id( int $id ): void {
		$this->id = max( 0, $id );
	}

	/**
	 * Whether this team corresponds to a saved post.
	 *
	 * @return bool
	 */
	public function exists(): bool {
		return $this->id > 0;
	}

	/**
	 * Post title (team name).
	 *
	 * @return string
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Set the team name (post title).
	 *
	 * @param string $name Post title.
	 * @return void
	 */
	public function set_name( string $name ): void {
		$this->name = $name;
	}

	/**
	 * Post slug (`post_name`).
	 *
	 * @return string
	 */
	public function get_slug(): string {
		return $this->slug;
	}

	/**
	 * Set the team slug (post name).
	 *
	 * @param string $slug Sanitized slug.
	 * @return void
	 */
	public function set_slug( string $slug ): void {
		$this->slug = $slug;
	}

	/**
	 * Post content (description / bio HTML).
	 *
	 * @return string
	 */
	public function get_description(): string {
		return $this->description;
	}

	/**
	 * Set the team description (post content).
	 *
	 * @param string $description Post content.
	 * @return void
	 */
	public function set_description( string $description ): void {
		$this->description = $description;
	}

	/**
	 * Post status (e.g. `publish`, `draft`).
	 *
	 * @return string
	 */
	public function get_status(): string {
		return $this->status;
	}

	/**
	 * Set the team post status.
	 *
	 * @param string $status Post status.
	 * @return void
	 */
	public function set_status( string $status ): void {
		$this->status = $status;
	}

	/**
	 * Owner user ID (`post_author`).
	 *
	 * @return int
	 */
	public function get_author_id(): int {
		return $this->author_id;
	}

	/**
	 * Set the team owner user ID (post author).
	 *
	 * @param int $author_id User ID.
	 * @return void
	 */
	public function set_author_id( int $author_id ): void {
		$this->author_id = max( 0, $author_id );
	}

	/**
	 * Team code meta.
	 *
	 * @return string
	 */
	public function get_code(): string {
		return $this->code;
	}

	/**
	 * Set the short team code.
	 *
	 * @param string $code Team code.
	 * @return void
	 */
	public function set_code( string $code ): void {
		$this->code = $code;
	}

	/**
	 * Team motto meta.
	 *
	 * @return string
	 */
	public function get_motto(): string {
		return $this->motto;
	}

	/**
	 * Set the team motto.
	 *
	 * @param string $motto Motto text.
	 * @return void
	 */
	public function set_motto( string $motto ): void {
		$this->motto = $motto;
	}

	/**
	 * Join mode option (validated elsewhere when persisting from admin/extension).
	 *
	 * @return string
	 */
	public function get_join_mode(): string {
		return $this->join_mode;
	}

	/**
	 * Set the join mode slug.
	 *
	 * @param string $join_mode Join mode slug.
	 * @return void
	 */
	public function set_join_mode( string $join_mode ): void {
		$this->join_mode = $join_mode;
	}

	/**
	 * Whether members can be invited.
	 *
	 * @return bool
	 */
	public function get_allow_invites(): bool {
		return $this->allow_invites;
	}

	/**
	 * Set whether members can be invited.
	 *
	 * @param bool $allow_invites Whether invites are enabled.
	 * @return void
	 */
	public function set_allow_invites( bool $allow_invites ): void {
		$this->allow_invites = $allow_invites;
	}

	/**
	 * Whether the team can be edited on the front end.
	 *
	 * @return bool
	 */
	public function get_allow_frontend_edit(): bool {
		return $this->allow_frontend_edit;
	}

	/**
	 * Set whether the team can be edited on the front end.
	 *
	 * @param bool $allow_frontend_edit Whether front-end manage is enabled.
	 * @return void
	 */
	public function set_allow_frontend_edit( bool $allow_frontend_edit ): void {
		$this->allow_frontend_edit = $allow_frontend_edit;
	}

	/**
	 * Whether managers can ban players.
	 *
	 * @return bool
	 */
	public function get_allow_ban_players(): bool {
		return $this->allow_ban_players;
	}

	/**
	 * Set whether managers can ban players.
	 *
	 * @param bool $allow_ban_players Whether banning is enabled.
	 * @return void
	 */
	public function set_allow_ban_players( bool $allow_ban_players ): void {
		$this->allow_ban_players = $allow_ban_players;
	}

	/**
	 * Whether this team accepts match challenges from other teams.
	 *
	 * @return bool
	 */
	public function get_accept_challenges(): bool {
		return $this->accept_challenges;
	}

	/**
	 * Set whether other teams can challenge this team.
	 *
	 * @param bool $accept_challenges Whether challenges are allowed.
	 * @return void
	 */
	public function set_accept_challenges( bool $accept_challenges ): void {
		$this->accept_challenges = $accept_challenges;
	}

	/**
	 * Whether visitors who are not signed in may challenge this team.
	 *
	 * @since 1.15.0
	 *
	 * @return bool
	 */
	public function get_accept_guest_challenges(): bool {
		return $this->accept_guest_challenges;
	}

	/**
	 * Set whether visitors who are not signed in may challenge this team.
	 *
	 * @since 1.15.0
	 *
	 * @param bool $accept Whether guest challenges are allowed.
	 * @return void
	 */
	public function set_accept_guest_challenges( bool $accept ): void {
		$this->accept_guest_challenges = $accept;
	}

	/**
	 * ISO country code (optional).
	 *
	 * @return string
	 */
	public function get_country(): string {
		return $this->country;
	}

	/**
	 * Set the ISO country code (sanitized as text).
	 *
	 * @param string $country ISO 3166-1 alpha-2 code or empty.
	 * @return void
	 */
	public function set_country( string $country ): void {
		$this->country = sanitize_text_field( $country );
	}

	/**
	 * Get the win count.
	 *
	 * @return int
	 */
	public function get_wins(): int {
		return $this->wins;
	}

	/**
	 * Set the win count (negative values are clamped to 0).
	 *
	 * @param int $wins Wins.
	 * @return void
	 */
	public function set_wins( int $wins ): void {
		$this->wins = max( 0, $wins );
	}

	/**
	 * Get the loss count.
	 *
	 * @return int
	 */
	public function get_losses(): int {
		return $this->losses;
	}

	/**
	 * Set the loss count (negative values are clamped to 0).
	 *
	 * @param int $losses Losses.
	 * @return void
	 */
	public function set_losses( int $losses ): void {
		$this->losses = max( 0, $losses );
	}

	/**
	 * Get the draw count.
	 *
	 * @return int
	 */
	public function get_draws(): int {
		return $this->draws;
	}

	/**
	 * Set the draw count (negative values are clamped to 0).
	 *
	 * @param int $draws Draws.
	 * @return void
	 */
	public function set_draws( int $draws ): void {
		$this->draws = max( 0, $draws );
	}

	/**
	 * Team avatar attachment ID.
	 *
	 * @return int
	 */
	public function get_avatar_id(): int {
		return $this->avatar_id;
	}

	/**
	 * Set the avatar attachment ID.
	 *
	 * @param int $avatar_id Attachment ID.
	 * @return void
	 */
	public function set_avatar_id( int $avatar_id ): void {
		$this->avatar_id = max( 0, $avatar_id );
	}

	/**
	 * Team cover attachment ID.
	 *
	 * @return int
	 */
	public function get_cover_id(): int {
		return $this->cover_id;
	}

	/**
	 * Set the cover attachment ID.
	 *
	 * @param int $cover_id Attachment ID.
	 * @return void
	 */
	public function set_cover_id( int $cover_id ): void {
		$this->cover_id = max( 0, $cover_id );
	}

	/**
	 * Raw roster map from storage (user ID => role slug).
	 *
	 * @return array<int, string>
	 */
	public function get_member_roles(): array {
		return $this->member_roles;
	}

	/**
	 * Replace the in-memory roster map (IDs coerced to positive integers).
	 *
	 * @param array<int|string, string> $roles User ID => role slug.
	 * @return void
	 */
	public function set_member_roles( array $roles ): void {
		$clean = array();
		foreach ( $roles as $uid => $role ) {
			$uid = (int) $uid;
			if ( $uid < 1 ) {
				continue;
			}
			$clean[ $uid ] = (string) $role;
		}
		$this->member_roles = $clean;
	}

	/**
	 * Create or update via the given store (`create` when ID is 0, else `update`).
	 *
	 * @param Team_Data_Store $store Active store.
	 * @return void
	 */
	public function save( Team_Data_Store $store ): void {
		if ( $this->id > 0 ) {
			$store->update( $this );
		} else {
			$store->create( $this );
		}
	}

	/**
	 * Trash or delete via the store.
	 *
	 * @param Team_Data_Store $store Active store.
	 * @param bool            $force When true, skip trash.
	 * @return bool True on success.
	 */
	public function delete( Team_Data_Store $store, bool $force = false ): bool {
		return $store->delete( $this, $force );
	}

	/**
	 * Public permalink for this team, or empty string if unsaved.
	 *
	 * @return string
	 */
	public function get_permalink(): string {
		if ( $this->id < 1 ) {
			return '';
		}
		$url = get_permalink( $this->id );

		return is_string( $url ) ? $url : '';
	}
}
