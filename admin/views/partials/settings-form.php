<?php
/**
 * Settings form for one section, rendered from AICXA_Settings::schema().
 *
 * Expects $aicxa_settings_section (section key).
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$aicxa_values = AICXA_Settings::all();
$aicxa_fields = array_filter(
	AICXA_Settings::schema(),
	function ( $field ) use ( $aicxa_settings_section ) {
		return $field['section'] === $aicxa_settings_section;
	}
);
$aicxa_opt    = AICXA_Settings::OPTION;

// options.php stores a "Settings saved." message; custom top-level pages must print it themselves.
settings_errors();
?>
<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="aicxa-card aicxa-form">
	<?php settings_fields( AICXA_Settings::GROUP ); ?>
	<input type="hidden" name="<?php echo esc_attr( $aicxa_opt ); ?>[_section]" value="<?php echo esc_attr( $aicxa_settings_section ); ?>">

	<?php foreach ( $aicxa_fields as $aicxa_key => $aicxa_field ) : ?>
		<?php
		$aicxa_id    = 'aicxa-' . str_replace( '_', '-', $aicxa_key );
		$aicxa_name  = $aicxa_opt . '[' . $aicxa_key . ']';
		$aicxa_value = $aicxa_values[ $aicxa_key ];
		$aicxa_desc  = isset( $aicxa_field['description'] ) ? $aicxa_field['description'] : '';
		?>
		<div class="aicxa-field aicxa-field--<?php echo esc_attr( $aicxa_field['type'] ); ?>">
			<div class="aicxa-field__label">
				<?php if ( 'bool' === $aicxa_field['type'] || 'post_types' === $aicxa_field['type'] ) : ?>
					<span class="aicxa-field__title" id="<?php echo esc_attr( $aicxa_id ); ?>-label"><?php echo esc_html( $aicxa_field['label'] ); ?></span>
				<?php else : ?>
					<label class="aicxa-field__title" for="<?php echo esc_attr( $aicxa_id ); ?>"><?php echo esc_html( $aicxa_field['label'] ); ?></label>
				<?php endif; ?>
			</div>
			<div class="aicxa-field__control">
				<?php
				switch ( $aicxa_field['type'] ) {
					case 'bool':
						?>
						<label class="aicxa-switch">
							<input type="checkbox" id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" value="1" aria-labelledby="<?php echo esc_attr( $aicxa_id ); ?>-label" <?php checked( (bool) $aicxa_value ); ?>>
							<span class="aicxa-switch__track" aria-hidden="true"></span>
						</label>
						<?php
						break;

					case 'textarea':
						?>
						<textarea id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" rows="3" maxlength="1000" class="large-text"><?php echo esc_textarea( $aicxa_value ); ?></textarea>
						<?php
						break;

					case 'rules':
						?>
						<textarea id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" rows="6" maxlength="10000" class="large-text code" placeholder="<?php echo esc_attr( isset( $aicxa_field['placeholder'] ) ? $aicxa_field['placeholder'] : __( 'opening hours, open today | We are open Monday to Friday, 9am to 5pm.', 'ai-customer-experience' ) ); ?>"><?php echo esc_textarea( $aicxa_value ); ?></textarea>
						<?php
						break;

					case 'email':
						?>
						<input type="email" id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" value="<?php echo esc_attr( $aicxa_value ); ?>" class="regular-text" placeholder="<?php echo esc_attr( 'lead_notification_email' === $aicxa_key ? get_option( 'admin_email' ) : '' ); ?>">
						<?php
						break;

					case 'url':
						?>
						<input type="text" id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" value="<?php echo esc_attr( $aicxa_value ); ?>" maxlength="500" class="regular-text code" inputmode="url" spellcheck="false" placeholder="/contact-us/">
						<?php
						break;

					case 'phone':
						?>
						<input type="tel" id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" value="<?php echo esc_attr( $aicxa_value ); ?>" maxlength="30" class="regular-text" autocomplete="off">
						<?php
						break;

					case 'selector':
						?>
						<input type="text" id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" value="<?php echo esc_attr( $aicxa_value ); ?>" maxlength="300" class="large-text code" spellcheck="false">
						<?php
						break;

					case 'int':
						?>
						<input type="number" id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" value="<?php echo esc_attr( $aicxa_value ); ?>" min="<?php echo esc_attr( $aicxa_field['min'] ); ?>" max="<?php echo esc_attr( $aicxa_field['max'] ); ?>" class="small-text">
						<?php
						break;

					case 'color':
						?>
						<input type="color" id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" value="<?php echo esc_attr( $aicxa_value ); ?>">
						<code class="aicxa-color-value"><?php echo esc_html( $aicxa_value ); ?></code>
						<?php
						break;

					case 'select':
						?>
						<select id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>">
							<?php foreach ( $aicxa_field['options'] as $aicxa_opt_value => $aicxa_opt_label ) : ?>
								<option value="<?php echo esc_attr( $aicxa_opt_value ); ?>" <?php selected( $aicxa_value, $aicxa_opt_value ); ?>><?php echo esc_html( $aicxa_opt_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php
						break;

					case 'image':
						$aicxa_img = $aicxa_value ? wp_get_attachment_image_url( (int) $aicxa_value, 'thumbnail' ) : '';
						?>
						<div class="aicxa-image-field" data-aicxa-image>
							<span class="aicxa-image-field__preview"<?php echo $aicxa_img ? '' : ' hidden'; ?>>
								<img src="<?php echo esc_url( $aicxa_img ); ?>" alt="" width="48" height="48">
							</span>
							<input type="hidden" id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" value="<?php echo esc_attr( $aicxa_value ); ?>">
							<button type="button" class="button" data-aicxa-image-choose><?php esc_html_e( 'Choose image', 'ai-customer-experience' ); ?></button>
							<button type="button" class="button-link aicxa-link-danger" data-aicxa-image-remove<?php echo $aicxa_img ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'ai-customer-experience' ); ?></button>
						</div>
						<?php
						break;

					case 'post_types':
						$aicxa_types = AICXA_Settings::indexable_post_types();
						?>
						<fieldset aria-labelledby="<?php echo esc_attr( $aicxa_id ); ?>-label" class="aicxa-checkgroup">
							<?php foreach ( $aicxa_types as $aicxa_type => $aicxa_type_label ) : ?>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $aicxa_name ); ?>[]" value="<?php echo esc_attr( $aicxa_type ); ?>" <?php checked( in_array( $aicxa_type, (array) $aicxa_value, true ) ); ?>>
									<?php echo esc_html( $aicxa_type_label ); ?> <code><?php echo esc_html( $aicxa_type ); ?></code>
								</label>
							<?php endforeach; ?>
							<?php
							// Preserve selected types whose plugin is inactive (e.g. WooCommerce products).
							foreach ( (array) $aicxa_value as $aicxa_type ) :
								if ( isset( $aicxa_types[ $aicxa_type ] ) ) {
									continue;
								}
								?>
								<label class="aicxa-muted">
									<input type="checkbox" name="<?php echo esc_attr( $aicxa_name ); ?>[]" value="<?php echo esc_attr( $aicxa_type ); ?>" checked>
									<code><?php echo esc_html( $aicxa_type ); ?></code> — <?php esc_html_e( 'not currently registered (plugin inactive?)', 'ai-customer-experience' ); ?>
								</label>
							<?php endforeach; ?>
						</fieldset>
						<?php
						break;

					case 'id_list':
						?>
						<input type="text" id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" value="<?php echo esc_attr( implode( ', ', (array) $aicxa_value ) ); ?>" class="regular-text" inputmode="numeric" placeholder="12, 48, 105">
						<?php
						break;

					default:
						?>
						<input type="text" id="<?php echo esc_attr( $aicxa_id ); ?>" name="<?php echo esc_attr( $aicxa_name ); ?>" value="<?php echo esc_attr( $aicxa_value ); ?>" maxlength="100" class="regular-text">
						<?php
				}
				?>
				<?php if ( $aicxa_desc ) : ?>
					<p class="aicxa-field__desc"><?php echo esc_html( $aicxa_desc ); ?></p>
				<?php endif; ?>
			</div>
		</div>
	<?php endforeach; ?>

	<div class="aicxa-form__actions">
		<?php submit_button( __( 'Save changes', 'ai-customer-experience' ), 'primary', 'submit', false ); ?>
	</div>
</form>
