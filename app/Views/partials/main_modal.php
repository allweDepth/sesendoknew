    <!-- =======================================================
     GLOBAL MODAL FORM (Styled Header Version)
======================================================= -->
    <div class="ui large modal" id="mainModal">

        <!-- HEADER CUSTOM -->
        <div class="ui basic segment dash_header">

            <h5 class="ui header">
                <i class="big icons" id="modal_icon_group">
                    <i class="teal folder icon" id="icon_modal_main"></i>
                    <i class="bottom right white corner add icon" id="icon_modal_corner"></i>
                </i>

                <div class="content">
                    siSendok
                    <div class="sub header" id="content_modal">
                        Form Data
                    </div>
                </div>
            </h5>

        </div>

        <!-- CONTENT -->
        <div class="scrolling content">

            <form class="ui form" id="form_modal">
                <!-- Dynamic FormEngine Render Here -->
            </form>

        </div>

        <!-- ACTION BUTTONS -->
        <div class="actions">

            <div class="ui basic red button deny">
                <i class="remove icon"></i>
                Tutup
            </div>

            <div class="ui positive right labeled icon button btnSubmit">
                Submit
                <i class="checkmark icon"></i>
            </div>

        </div>

    </div>

    <!-- Dialog pemberitahuan dan konfirmasi bersama -->
    <div class="ui small modal workspace-notice-modal" id="globalDialog"
         role="dialog" aria-modal="true" aria-labelledby="dialogTitle" aria-describedby="dialogMessage">
        <div class="header" id="dialogTitle">Konfirmasi</div>
        <div class="content">
            <p id="dialogMessage"></p>
            <form class="ui form" hidden>
                <div class="field">
                    <label for="dialogInput"></label>
                    <input id="dialogInput" autocomplete="off">
                </div>
            </form>
            <p id="dialogError" class="ui negative message" role="alert" hidden></p>
        </div>
        <div class="actions">
            <button type="button" class="ui labeled icon button cancel"><i class="times icon" aria-hidden="true"></i><span class="btn-text">Batal</span></button>
            <button type="button" class="ui red labeled icon button approve"><i class="check icon" aria-hidden="true"></i><span class="btn-text">Ya</span></button>
        </div>
    </div>
