( function ( mw ) {
	bs.util.registerNamespace( 'bs.swmconnector.formelement' );

	bs.swmconnector.formelement.DatePicker = function () {
		bs.swmconnector.formelement.DatePicker.parent.call( this );
	};

	OO.inheritClass( bs.swmconnector.formelement.DatePicker, mw.ext.forms.formElement.InputFormElement );

	bs.swmconnector.formelement.DatePicker.prototype.getElementConfig = function () {
		const config = bs.swmconnector.formelement.DatePicker.parent.prototype
			.getElementConfigInternal.call( this );
		return this.returnConfig( config );
	};

	bs.swmconnector.formelement.DatePicker.prototype.getType = function () {
		return 'bs_smwconnector_date_picker';
	};

	bs.swmconnector.formelement.DatePicker.prototype.getWidgets = function () {
		return {
			view: OO.ui.LabelWidget,
			edit: OOJSPlus.ui.widget.DateInputWidget
		};
	};

	mw.ext.forms.registry.Type.register(
		'bs_smwconnector_date_picker', new bs.swmconnector.formelement.DatePicker()
	);

}( mediaWiki ) );
